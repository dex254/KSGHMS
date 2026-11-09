<?php

namespace App\Services\Reporting;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use App\Models\User;
use App\Services\Records\Calculations;
use Illuminate\Support\Collection;

/**
 * The single reporting engine. Builds a report structure from submitted
 * operational records for any period and campus selection; the HTML view,
 * Excel, PDF and CSV exporters and the dashboards all render this structure.
 *
 * Only completed submissions (not drafts or rejected records) are counted.
 */
class ReportBuilder
{
    public const TYPES = [
        'comprehensive' => 'Comprehensive operational report',
        'consolidated' => 'Consolidated institutional report',
        'campus' => 'Individual campus report',
        'catering' => 'Catering report',
        'housekeeping' => 'Housekeeping report',
        'hospitality' => 'Hospitality report',
        'conference' => 'Conference report',
        'comparison' => 'Campus comparison report',
        'compliance' => 'Reporting compliance report',
    ];

    /** Types that require institution-wide reporting permission. */
    public const CONSOLIDATED_TYPES = ['comprehensive', 'consolidated', 'comparison', 'compliance'];

    private const SECTIONS = [
        'comprehensive' => ['catering', 'housekeeping', 'hospitality', 'conference', 'comparison', 'compliance'],
        'consolidated' => ['catering', 'housekeeping', 'hospitality', 'conference', 'comparison'],
        'campus' => ['catering', 'housekeeping', 'hospitality', 'conference', 'compliance'],
        'catering' => ['catering'],
        'housekeeping' => ['housekeeping'],
        'hospitality' => ['hospitality'],
        'conference' => ['conference'],
        'comparison' => ['comparison'],
        'compliance' => ['compliance'],
    ];

    public function __construct(private ComplianceEngine $compliance) {}

    /**
     * @param  Collection<int, Campus>  $campuses
     * @param  array<int, string>|null  $modules  limit module sections (scheduler option)
     * @return array<string, mixed>
     */
    public function build(string $type, ReportingPeriod $period, Collection $campuses, ?User $generatedBy = null, ?array $modules = null): array
    {
        $sections = self::SECTIONS[$type] ?? throw new \InvalidArgumentException("Unknown report type [{$type}]");
        if ($modules) {
            $sections = array_values(array_filter($sections, fn ($s) => ! in_array($s, ['catering', 'housekeeping', 'hospitality', 'conference'], true) || in_array($s, $modules, true)));
        }

        $campuses = $campuses->sortBy('name')->values();
        $ids = $campuses->pluck('id')->all();

        $report = [
            'type' => $type,
            'title' => self::TYPES[$type].($campuses->count() === 1 ? ' – '.$campuses->first()->name : ''),
            'period' => $period,
            'campuses' => $campuses,
            'campus_label' => $this->campusLabel($campuses),
            'generated_at' => now(),
            'generated_by' => $generatedBy?->name ?? 'System (scheduled)',
            'sections' => $sections,
            'buckets' => $period->buckets(),
        ];

        $needsModules = array_intersect($sections, ['catering', 'housekeeping', 'hospitality', 'conference', 'comparison']);
        if ($needsModules) {
            $report['catering'] = $this->catering($period, $ids, $campuses);
            $report['housekeeping'] = $this->housekeeping($period, $ids, $campuses);
            $report['hospitality'] = $this->hospitality($period, $ids, $campuses);
            $report['conference'] = $this->conference($period, $ids, $campuses);
        }

        if (in_array('compliance', $sections, true) || in_array('comparison', $sections, true)) {
            $moduleFilter = $modules ? array_map(fn ($m) => OperationalModule::from($m), $modules) : null;
            $report['compliance'] = $this->compliance->evaluate($period, $campuses, $moduleFilter);
        }

        if (in_array('comparison', $sections, true)) {
            $report['comparison'] = $this->comparison($report, $campuses);
        }

        $report['summary'] = $this->summary($report);

        return $report;
    }

    /** @return array<string, mixed> */
    public function catering(ReportingPeriod $period, array $campusIds, Collection $campuses): array
    {
        $records = CateringDailyRecord::query()
            ->completed()->forCampuses($campusIds)->betweenDates($period->from, $period->to)
            ->with(['campus:id,name,code', 'submitter:id,name'])
            ->orderBy('reporting_date')->get();

        $metrics = ['paid_staff', 'unpaid_staff', 'total_staff', 'other_participants', 'total_participants'];
        $totals = $this->sum($records, $metrics);
        $days = max(1, $records->pluck('reporting_date')->unique()->count());

        return [
            'label' => 'Catering',
            'count' => $records->count(),
            'metrics' => [
                'paid_staff' => 'Paid KSG staff fed', 'unpaid_staff' => 'Unpaid KSG staff fed',
                'total_staff' => 'Total KSG staff fed', 'other_participants' => 'Other participants fed',
                'total_participants' => 'Total participants fed',
            ],
            'totals' => $totals,
            'averages' => ['total_participants_per_day' => round($totals['total_participants'] / $days, 1)],
            'by_bucket' => $this->byBucket($records, $period, $metrics),
            'by_campus' => $this->byCampus($records, $campuses, $metrics),
            'columns' => ['reporting_date' => 'Date', 'campus' => 'Campus', 'reference' => 'Reference', 'paid_staff' => 'Paid staff',
                'unpaid_staff' => 'Unpaid staff', 'total_staff' => 'Total staff', 'other_participants' => 'Other', 'total_participants' => 'Total fed',
                'status' => 'Status', 'submitted_by' => 'Submitted by'],
            'rows' => $records->map(fn (CateringDailyRecord $r) => $this->row($r, [
                'paid_staff' => $r->paid_staff, 'unpaid_staff' => $r->unpaid_staff, 'total_staff' => $r->total_staff,
                'other_participants' => $r->other_participants, 'total_participants' => $r->total_participants,
            ]))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function housekeeping(ReportingPeriod $period, array $campusIds, Collection $campuses): array
    {
        $records = HousekeepingDailyRecord::query()
            ->completed()->forCampuses($campusIds)->betweenDates($period->from, $period->to)
            ->with(['campus:id,name,code', 'submitter:id,name'])
            ->orderBy('reporting_date')->get();

        $metrics = ['total_rooms', 'rooms_out_of_service', 'available_rooms', 'rooms_occupied', 'rooms_slept_in', 'vacant_rooms'];
        $withRate = function (array $t) {
            $t['occupancy_rate'] = Calculations::percentage($t['rooms_occupied'], $t['available_rooms'], 1);

            return $t;
        };

        return [
            'label' => 'Housekeeping',
            'count' => $records->count(),
            'metrics' => [
                'total_rooms' => 'Total rooms (room-nights)', 'rooms_out_of_service' => 'Rooms out of service',
                'available_rooms' => 'Available rooms', 'rooms_occupied' => 'Rooms occupied',
                'rooms_slept_in' => 'Rooms slept in', 'vacant_rooms' => 'Vacant rooms', 'occupancy_rate' => 'Average occupancy (%)',
            ],
            'totals' => $withRate($this->sum($records, $metrics)),
            'averages' => [],
            'by_bucket' => array_map($withRate, $this->byBucket($records, $period, $metrics)),
            'by_campus' => array_map($withRate, $this->byCampus($records, $campuses, $metrics)),
            'columns' => ['reporting_date' => 'Date', 'campus' => 'Campus', 'reference' => 'Reference', 'total_rooms' => 'Total',
                'rooms_out_of_service' => 'Out of service', 'available_rooms' => 'Available', 'rooms_occupied' => 'Occupied',
                'rooms_slept_in' => 'Slept in', 'vacant_rooms' => 'Vacant', 'occupancy_rate' => 'Occupancy %', 'status' => 'Status', 'submitted_by' => 'Submitted by'],
            'rows' => $records->map(fn (HousekeepingDailyRecord $r) => $this->row($r, [
                'total_rooms' => $r->total_rooms, 'rooms_out_of_service' => $r->rooms_out_of_service, 'available_rooms' => $r->available_rooms,
                'rooms_occupied' => $r->rooms_occupied, 'rooms_slept_in' => $r->rooms_slept_in, 'vacant_rooms' => $r->vacant_rooms,
                'occupancy_rate' => $r->occupancy_rate,
            ]))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function hospitality(ReportingPeriod $period, array $campusIds, Collection $campuses): array
    {
        $records = HospitalityRecord::query()
            ->completed()->forCampuses($campusIds)->betweenDates($period->from, $period->to)
            ->with(['campus:id,name,code', 'submitter:id,name', 'category:id,name'])
            ->orderBy('reporting_date')->get();

        $metrics = ['services', 'guests_served', 'ksg_staff_served', 'external_guests_served', 'total_beneficiaries', 'additional_costs'];
        $records->each(fn ($r) => $r->setAttribute('services', 1));

        return [
            'label' => 'Hospitality',
            'count' => $records->count(),
            'metrics' => [
                'services' => 'Hospitality services', 'guests_served' => 'Guests served', 'ksg_staff_served' => 'KSG staff served',
                'external_guests_served' => 'External guests served', 'total_beneficiaries' => 'Total beneficiaries', 'additional_costs' => 'Additional costs (KES)',
            ],
            'totals' => $this->sum($records, $metrics),
            'averages' => [],
            'by_category' => $records->groupBy(fn ($r) => $r->category?->name ?? 'Uncategorised')
                ->map(fn ($group) => ['services' => $group->count(), 'total_beneficiaries' => (int) $group->sum('total_beneficiaries')])->sortKeys()->all(),
            'by_bucket' => $this->byBucket($records, $period, $metrics),
            'by_campus' => $this->byCampus($records, $campuses, $metrics),
            'columns' => ['reporting_date' => 'Date', 'campus' => 'Campus', 'reference' => 'Reference', 'category' => 'Service category',
                'guests_served' => 'Guests', 'ksg_staff_served' => 'KSG staff', 'external_guests_served' => 'External', 'total_beneficiaries' => 'Total',
                'duration_hours' => 'Hours', 'status' => 'Status', 'submitted_by' => 'Submitted by'],
            'rows' => $records->map(fn (HospitalityRecord $r) => $this->row($r, [
                'category' => $r->category?->name ?? $r->service_type, 'guests_served' => $r->guests_served, 'ksg_staff_served' => $r->ksg_staff_served,
                'external_guests_served' => $r->external_guests_served, 'total_beneficiaries' => $r->total_beneficiaries,
                'duration_hours' => $r->duration_hours !== null ? (float) $r->duration_hours : null,
            ]))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function conference(ReportingPeriod $period, array $campusIds, Collection $campuses): array
    {
        $records = ConferenceRecord::query()
            ->completed()->notCancelled()->forCampuses($campusIds)
            ->whereRaw('COALESCE(start_date, reporting_date) BETWEEN ? AND ?', [$period->from->toDateString(), $period->to->toDateString()])
            ->with(['campus:id,name,code', 'submitter:id,name', 'category:id,name'])
            ->orderByRaw('COALESCE(start_date, reporting_date)')->get();

        $records->each(fn ($r) => $r->setAttribute('conferences', 1));
        $metrics = ['conferences', 'ksg_participants', 'external_participants', 'total_participants', 'rooms_allocated'];
        $bucketDate = fn ($r) => $r->start_date ?? $r->reporting_date;

        return [
            'label' => 'Conferences',
            'count' => $records->count(),
            'metrics' => [
                'conferences' => 'Conferences', 'ksg_participants' => 'KSG participants', 'external_participants' => 'External participants',
                'total_participants' => 'Total participants', 'rooms_allocated' => 'Rooms allocated',
            ],
            'totals' => $this->sum($records, $metrics),
            'averages' => [],
            'timeline' => $records->countBy(fn (ConferenceRecord $r) => $r->timeline())->all() + ['upcoming' => 0, 'ongoing' => 0, 'completed' => 0],
            'venues' => $records->pluck('venue')->filter()->countBy()->sortDesc()->all(),
            'by_bucket' => $this->byBucket($records, $period, $metrics, $bucketDate),
            'by_campus' => $this->byCampus($records, $campuses, $metrics),
            'columns' => ['reporting_date' => 'Start date', 'campus' => 'Campus', 'reference' => 'Reference', 'name' => 'Conference',
                'venue' => 'Venue', 'number_of_days' => 'Days', 'ksg_participants' => 'KSG', 'external_participants' => 'External',
                'total_participants' => 'Total', 'timeline' => 'Stage', 'status' => 'Status', 'submitted_by' => 'Submitted by'],
            'rows' => $records->map(fn (ConferenceRecord $r) => array_merge($this->row($r, [
                'name' => $r->name, 'venue' => $r->venue, 'number_of_days' => $r->number_of_days, 'ksg_participants' => $r->ksg_participants,
                'external_participants' => $r->external_participants, 'total_participants' => $r->total_participants, 'timeline' => ucfirst($r->timeline()),
            ]), ['reporting_date' => ($r->start_date ?? $r->reporting_date)->toDateString()]))->all(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function comparison(array $report, Collection $campuses): array
    {
        return $campuses->map(fn (Campus $c) => [
            'campus_id' => $c->id,
            'campus' => $c->name,
            'compliance' => $report['compliance']['by_campus'][$c->id]['percentage'] ?? null,
            'missing' => $report['compliance']['by_campus'][$c->id]['missing'] ?? 0,
            'participants_fed' => $report['catering']['by_campus'][$c->id]['total_participants'] ?? 0,
            'paid_staff' => $report['catering']['by_campus'][$c->id]['paid_staff'] ?? 0,
            'unpaid_staff' => $report['catering']['by_campus'][$c->id]['unpaid_staff'] ?? 0,
            'rooms_occupied' => $report['housekeeping']['by_campus'][$c->id]['rooms_occupied'] ?? 0,
            'rooms_slept_in' => $report['housekeeping']['by_campus'][$c->id]['rooms_slept_in'] ?? 0,
            'occupancy_rate' => $report['housekeeping']['by_campus'][$c->id]['occupancy_rate'] ?? 0,
            'hospitality_services' => $report['hospitality']['by_campus'][$c->id]['services'] ?? 0,
            'hospitality_guests' => $report['hospitality']['by_campus'][$c->id]['total_beneficiaries'] ?? 0,
            'conferences' => $report['conference']['by_campus'][$c->id]['conferences'] ?? 0,
            'conference_participants' => $report['conference']['by_campus'][$c->id]['total_participants'] ?? 0,
        ])->all();
    }

    /** @return array<int, array{0: string, 1: string|int|float|null}> */
    private function summary(array $report): array
    {
        $summary = [['Campuses covered', $report['campuses']->count()]];

        if (isset($report['catering']) && array_intersect($report['sections'], ['catering', 'comparison'])) {
            $c = $report['catering']['totals'];
            array_push($summary, ['Total participants fed', $c['total_participants']], ['Paid KSG staff fed', $c['paid_staff']],
                ['Unpaid KSG staff fed', $c['unpaid_staff']], ['Other participants fed', $c['other_participants']]);
        }
        if (isset($report['housekeeping']) && array_intersect($report['sections'], ['housekeeping', 'comparison'])) {
            $h = $report['housekeeping']['totals'];
            array_push($summary, ['Rooms occupied', $h['rooms_occupied']], ['Rooms slept in', $h['rooms_slept_in']],
                ['Vacant rooms', $h['vacant_rooms']], ['Rooms out of service', $h['rooms_out_of_service']], ['Average occupancy', $h['occupancy_rate'].'%']);
        }
        if (isset($report['hospitality']) && array_intersect($report['sections'], ['hospitality', 'comparison'])) {
            $s = $report['hospitality']['totals'];
            array_push($summary, ['Hospitality services', $s['services']], ['Hospitality beneficiaries', $s['total_beneficiaries']]);
        }
        if (isset($report['conference']) && array_intersect($report['sections'], ['conference', 'comparison'])) {
            $f = $report['conference']['totals'];
            array_push($summary, ['Conferences', $f['conferences']], ['Conference participants', $f['total_participants']],
                ['KSG participants', $f['ksg_participants']], ['External participants', $f['external_participants']]);
        }
        if (isset($report['compliance'])) {
            $o = $report['compliance']['overall'];
            array_push($summary, ['Reporting compliance', $o['percentage'] === null ? 'n/a' : $o['percentage'].'%'],
                ['Required submissions', $o['required']], ['Missing submissions', $o['missing']], ['Late submissions', $o['late']]);
        }

        return $summary;
    }

    private function campusLabel(Collection $campuses): string
    {
        $active = Campus::active()->count();

        return $campuses->count() >= $active && $campuses->count() > 1 ? 'All campuses' : $campuses->pluck('name')->join(', ');
    }

    /** @return array<string, int|float> */
    private function sum(Collection $records, array $metrics): array
    {
        return collect($metrics)->mapWithKeys(fn ($m) => [$m => $this->number($records->sum(fn ($r) => (float) $r->{$m}))])->all();
    }

    /** @return array<string, array<string, mixed>> */
    private function byBucket(Collection $records, ReportingPeriod $period, array $metrics, ?\Closure $date = null): array
    {
        $date ??= fn ($r) => $r->reporting_date;
        $grouped = $records->groupBy(fn ($r) => $period->bucketKey($date($r)));

        return $period->buckets()->map(fn (string $label, string $key) => ['label' => $label]
            + $this->sum($grouped->get($key, collect()), $metrics))->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function byCampus(Collection $records, Collection $campuses, array $metrics): array
    {
        $grouped = $records->groupBy('campus_id');

        return $campuses->mapWithKeys(fn (Campus $c) => [$c->id => ['campus' => $c->name, 'reports' => $grouped->get($c->id, collect())->count()]
            + $this->sum($grouped->get($c->id, collect()), $metrics)])->all();
    }

    /** @return array<string, mixed> */
    private function row($record, array $values): array
    {
        return [
            'reporting_date' => $record->reporting_date->toDateString(),
            'campus' => $record->campus->name,
            'reference' => $record->reference,
        ] + $values + [
            'status' => $record->status->label().($record->is_late ? ' (late)' : ''),
            'submitted_by' => $record->submitter?->name,
            'url' => $record->url(),
        ];
    }

    private function number(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : round($value, 2);
    }
}
