<?php

namespace App\Services\Reporting;

use App\Enums\ComplianceStatus;
use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\CorrectionRequest;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use App\Models\User;
use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(private ReportBuilder $reports, private ComplianceEngine $compliance) {}

    /**
     * Institution-wide figures for the management dashboard.
     *
     * @param  Collection<int, Campus>  $campuses
     * @return array<string, mixed>
     */
    public function management(ReportingPeriod $period, Collection $campuses, User $user): array
    {
        $report = $this->reports->build('comprehensive', $period, $campuses, $user);

        $pendingCorrections = CorrectionRequest::query()->pending()->whereIn('campus_id', $campuses->pluck('id'))->count();

        $c = $report['catering']['totals'];
        $h = $report['housekeeping']['totals'];
        $s = $report['hospitality']['totals'];
        $f = $report['conference']['totals'];
        $o = $report['compliance']['overall'];

        return [
            'report' => $report,
            'cards' => [
                ['Total campuses', $campuses->count(), null],
                ['Total participants fed', $c['total_participants'], 'catering'],
                ['Paid KSG staff fed', $c['paid_staff'], 'catering'],
                ['Unpaid KSG staff fed', $c['unpaid_staff'], 'catering'],
                ['Rooms occupied', $h['rooms_occupied'], 'housekeeping'],
                ['Participant rooms', $h['participant_rooms'], 'housekeeping'],
                ['Staff rooms', $h['staff_rooms'], 'housekeeping'],
                ['Vacant rooms', $h['vacant_rooms'], 'housekeeping'],
                ['Average occupancy', $h['occupancy_rate'].'%', 'housekeeping'],
                ['Total conferences', $f['conferences'], 'conference'],
                ['Conference participants', $f['total_participants'], 'conference'],
                ['Hospitality guests', $s['total_beneficiaries'], 'hospitality'],
                ['Reporting compliance', $o['percentage'] === null ? 'n/a' : $o['percentage'].'%', 'compliance', $o['indicator']],
                ['Missing submissions', $o['missing'], 'compliance', $o['missing'] > 0 ? 'red' : 'green'],
                ['Pending corrections', $pendingCorrections, 'corrections', $pendingCorrections > 0 ? 'amber' : null],
            ],
            'charts' => $this->charts($report),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function charts(array $report): array
    {
        $comparison = collect($report['comparison'] ?? []);
        $labels = $comparison->pluck('campus')->all();
        $campusLinks = $comparison->map(fn ($c) => route('campuses.show', $c['campus_id']))->all();
        $buckets = collect($report['buckets']);

        return [
            'compliance' => ['type' => 'bar', 'labels' => $labels, 'links' => $campusLinks, 'percent' => true,
                'datasets' => [['label' => 'Compliance %', 'data' => $comparison->pluck('compliance')->map(fn ($v) => $v ?? 0)->all()]]],
            'catering' => ['type' => 'bar', 'labels' => $labels, 'links' => $campusLinks, 'stacked' => true,
                'datasets' => [
                    ['label' => 'Paid KSG staff', 'data' => $comparison->pluck('paid_staff')->all()],
                    ['label' => 'Unpaid KSG staff', 'data' => $comparison->pluck('unpaid_staff')->all()],
                    ['label' => 'Other participants', 'data' => $comparison->map(fn ($c) => $c['participants_fed'] - $c['paid_staff'] - $c['unpaid_staff'])->all()],
                ]],
            'occupancy' => ['type' => 'bar', 'labels' => $labels, 'links' => $campusLinks, 'percent' => true,
                'datasets' => [['label' => 'Occupancy %', 'data' => $comparison->pluck('occupancy_rate')->all()]]],
            'rooms' => ['type' => 'bar', 'labels' => $labels, 'links' => $campusLinks, 'stacked' => true,
                'datasets' => [
                    ['label' => 'Participant rooms', 'data' => $comparison->pluck('participant_rooms')->all()],
                    ['label' => 'Staff rooms', 'data' => $comparison->pluck('staff_rooms')->all()],
                ]],
            'hospitality' => ['type' => 'bar', 'labels' => $labels, 'links' => $campusLinks,
                'datasets' => [
                    ['label' => 'Services', 'data' => $comparison->pluck('hospitality_services')->all()],
                    ['label' => 'Guests served', 'data' => $comparison->pluck('hospitality_guests')->all()],
                ]],
            'conferences' => ['type' => 'bar', 'labels' => $labels, 'links' => $campusLinks,
                'datasets' => [
                    ['label' => 'Conferences', 'data' => $comparison->pluck('conferences')->all()],
                    ['label' => 'Participants', 'data' => $comparison->pluck('conference_participants')->all()],
                ]],
            'trend' => ['type' => 'line', 'labels' => $buckets->values()->all(),
                'datasets' => [
                    ['label' => 'Participants fed', 'data' => $buckets->keys()->map(fn ($k) => $report['catering']['by_bucket'][$k]['total_participants'] ?? 0)->all()],
                    ['label' => 'Rooms occupied', 'data' => $buckets->keys()->map(fn ($k) => $report['housekeeping']['by_bucket'][$k]['rooms_occupied'] ?? 0)->all()],
                    ['label' => 'Conference participants', 'data' => $buckets->keys()->map(fn ($k) => $report['conference']['by_bucket'][$k]['total_participants'] ?? 0)->all()],
                ]],
        ];
    }

    /**
     * Operational dashboard for campus housekeepers and support staff.
     *
     * @return array<string, mixed>
     */
    public function campus(ResolvedRoleCentre $resolved, User $user): array
    {
        $campuses = $resolved->campuses;
        $ids = $campuses->pluck('id')->all();
        $today = ReportingPeriod::between(today(), today(), 'daily', 'Today');
        $lastWeek = ReportingPeriod::between(today()->subDays(7), today()->subDay(), 'custom', 'Last 7 days');

        $enterable = collect(OperationalModule::cases())->filter(fn ($m) => $resolved->can($m->entryPermission()));

        $todayCompliance = $this->compliance->evaluate($today, $campuses, $enterable->values()->all());
        $weekCompliance = $this->compliance->evaluate($lastWeek, $campuses, $enterable->values()->all());

        $pending = [];
        foreach ($campuses as $campus) {
            foreach ($enterable as $module) {
                $status = $todayCompliance['cells'][$campus->id][$module->value][today()->toDateString()] ?? null;
                if ($status && ! $status->isComplete() && $status !== ComplianceStatus::NotApplicable) {
                    $pending[] = ['campus' => $campus, 'module' => $module, 'status' => $status];
                }
            }
        }

        $missing = [];
        foreach ($weekCompliance['cells'] as $campusId => $modules) {
            foreach ($modules as $module => $days) {
                foreach ($days as $date => $status) {
                    if (in_array($status, [ComplianceStatus::Missing, ComplianceStatus::Incomplete], true)) {
                        $missing[] = ['campus' => $campuses->firstWhere('id', $campusId), 'module' => OperationalModule::from($module), 'date' => $date, 'status' => $status];
                    }
                }
            }
        }

        $count = fn (\Closure $scope) => collect(OperationalModule::cases())->sum(fn ($m) => $scope($m->modelClass()::query()->forCampuses($ids))->count());

        return [
            'campuses' => $campuses,
            'pending' => $pending,
            'missing' => $missing,
            'stats' => [
                'completed' => $count(fn ($q) => $q->completed()->whereBetween('reporting_date', [today()->startOfMonth()->toDateString(), today()->toDateString()])),
                'drafts' => $count(fn ($q) => $q->where('status', RecordStatus::Draft->value)->where('created_by', $user->id)),
                'locked' => $count(fn ($q) => $q->whereNotNull('locked_at')->whereBetween('reporting_date', [today()->startOfMonth()->toDateString(), today()->toDateString()])),
                'corrections' => CorrectionRequest::query()->forCampuses($ids)->whereIn('status', ['pending', 'approved'])->count(),
                'missing' => count($missing),
            ],
            'today' => [
                'catering' => CateringDailyRecord::query()->forCampuses($ids)->whereDate('reporting_date', today())->get(),
                'housekeeping' => HousekeepingDailyRecord::query()->forCampuses($ids)->whereDate('reporting_date', today())->get(),
                'hospitality' => HospitalityRecord::query()->forCampuses($ids)->whereDate('reporting_date', today())->count(),
                'conferences' => ConferenceRecord::query()->forCampuses($ids)->notCancelled()
                    ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->count(),
            ],
            'activity' => AuditLog::query()->whereIn('campus_id', $ids)->latest('created_at')->latest('id')->limit(10)->get(),
        ];
    }
}
