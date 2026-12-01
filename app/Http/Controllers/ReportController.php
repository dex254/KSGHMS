<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Services\AuditLogger;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Reporting\DashboardService;
use App\Services\Reporting\FinancialSummary;
use App\Services\Reporting\PeriodResolver;
use App\Services\Reporting\ReportBuilder;
use App\Services\Reporting\ReportExporter;
use App\Services\Reporting\ReportingPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private ReportBuilder $builder,
        private PeriodResolver $periods,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request, ResolvedRoleCentre $resolved): View
    {
        return view('reports.index', [
            'types' => $this->allowedTypes($resolved),
            'campuses' => $this->accessibleCampuses($resolved),
            'periodOptions' => PeriodResolver::OPTIONS,
        ]);
    }

    public function show(Request $request, ResolvedRoleCentre $resolved, DashboardService $dashboards): View
    {
        [$type, $period, $campuses] = $this->criteria($request, $resolved);
        $report = $this->builder->build($type, $period, $campuses, $request->user(), breakdown: $this->breakdown($request), compareWith: $this->periods->shift($period, -1));

        $this->audit->log('report_generated', 'reports', null, 'Generated '.$report['title'].' for '.$period->label,
            context: ['type' => $type, 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString(), 'campuses' => $campuses->pluck('code')->all()]);

        return view('reports.show', [
            'report' => $report,
            'charts' => isset($report['comparison']) ? $dashboards->charts($report) : $this->moduleCharts($report),
            'query' => $request->query(),
            'navigation' => $this->navigation($request, $period),
            'canExport' => $resolved->can('reports.export'),
        ]);
    }

    public function export(Request $request, string $format, ResolvedRoleCentre $resolved, ReportExporter $exporter): Response
    {
        abort_unless($resolved->can('reports.export'), 403);
        abort_unless(in_array($format, ['xlsx', 'pdf', 'csv'], true), 404);

        [$type, $period, $campuses] = $this->criteria($request, $resolved);
        $report = $this->builder->build($type, $period, $campuses, $request->user(), breakdown: $this->breakdown($request), compareWith: $this->periods->shift($period, -1));

        $this->audit->log('report_downloaded', 'reports', null, 'Downloaded '.$report['title'].' ('.strtoupper($format).') for '.$period->label,
            context: ['type' => $type, 'format' => $format, 'campuses' => $campuses->pluck('code')->all()]);

        $mime = ['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pdf' => 'application/pdf', 'csv' => 'text/csv'][$format];
        $body = match ($format) {
            'xlsx' => $exporter->excel($report),
            'pdf' => $exporter->pdf($report),
            'csv' => $exporter->csv($report),
        };

        return response($body, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$exporter->filename($report, $format).'"',
        ]);
    }

    public function comparison(Request $request, ResolvedRoleCentre $resolved, DashboardService $dashboards): View
    {
        $request->merge(['type' => 'comparison']);

        return $this->show($request, $resolved, $dashboards);
    }

    public function compliance(Request $request, ResolvedRoleCentre $resolved, DashboardService $dashboards): View
    {
        $request->merge(['type' => 'compliance', 'period' => $request->query('period', 'this_week')]);

        return $this->show($request, $resolved, $dashboards);
    }

    /**
     * Links to the same report for the previous and next period; no next
     * link once that period would start after today.
     *
     * @return array{previous: array{label: string, url: string}, next: array{label: string, url: string}|null}
     */
    private function navigation(Request $request, ReportingPeriod $period): array
    {
        $keep = collect($request->query())->except(PeriodResolver::QUERY_KEYS)->all();
        $link = function (ReportingPeriod $target) use ($request, $keep) {
            return ['label' => $target->label, 'url' => route($request->route()->getName(), $keep + $this->periods->query($target))];
        };
        $next = $this->periods->shift($period, 1);

        return [
            'previous' => $link($this->periods->shift($period, -1)),
            'next' => $next->from->isAfter(today()) ? null : $link($next),
        ];
    }

    /** Financial summary columns requested: day, week, month or quarter (null = by period length). */
    private function breakdown(Request $request): ?string
    {
        return $request->validate(['breakdown' => ['nullable', Rule::in(array_keys(FinancialSummary::UNITS))]])['breakdown'] ?? null;
    }

    /** @return array{0: string, 1: ReportingPeriod, 2: Collection<int, Campus>} */
    private function criteria(Request $request, ResolvedRoleCentre $resolved): array
    {
        $types = $this->allowedTypes($resolved);
        abort_if($types === [], 403);

        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(ReportBuilder::TYPES))],
            'campus_ids' => ['nullable', 'array'],
            'campus_ids.*' => ['integer'],
        ]);
        $type = $data['type'] ?? array_key_first($types);

        abort_unless(array_key_exists($type, $types), 403, 'You are not authorised to generate this report type.');

        $accessible = $this->accessibleCampuses($resolved);
        $requested = collect($data['campus_ids'] ?? [])->map(fn ($id) => (int) $id)->filter();

        if ($requested->isNotEmpty() && $requested->diff($accessible->pluck('id'))->isNotEmpty()) {
            abort(403, 'You can only report on campuses you are assigned to.');
        }

        $campuses = $requested->isNotEmpty() ? $accessible->whereIn('id', $requested->all())->values() : $accessible;

        if ($type === 'campus') {
            if ($campuses->count() !== 1) {
                throw ValidationException::withMessages(['campus_ids' => 'Select exactly one campus for an individual campus report.']);
            }
        }
        if ($campuses->isEmpty()) {
            throw ValidationException::withMessages(['campus_ids' => 'Select at least one campus.']);
        }

        return [$type, $this->periods->resolve($request->query(), 'this_month'), $campuses];
    }

    /** @return array<string, string> */
    private function allowedTypes(ResolvedRoleCentre $resolved): array
    {
        if ($resolved->can('reports.consolidated')) {
            return ReportBuilder::TYPES;
        }
        if ($resolved->can('reports.view')) {
            return collect(ReportBuilder::TYPES)->except(ReportBuilder::CONSOLIDATED_TYPES)->all();
        }

        return [];
    }

    private function accessibleCampuses(ResolvedRoleCentre $resolved): Collection
    {
        return $resolved->hasAllCampusAccess() ? Campus::orderBy('name')->get() : $resolved->campuses->sortBy('name')->values();
    }

    /** Trend charts for single-module reports. */
    private function moduleCharts(array $report): array
    {
        $buckets = collect($report['buckets']);
        $charts = [];
        $series = [
            'catering' => ['Participants fed' => 'total_participants', 'Paid KSG staff' => 'paid_staff', 'Unpaid KSG staff' => 'unpaid_staff'],
            'housekeeping' => ['Rooms occupied' => 'rooms_occupied', 'Participant rooms' => 'participant_rooms', 'Staff rooms' => 'staff_rooms', 'Vacant rooms' => 'vacant_rooms'],
            'hospitality' => ['Beneficiaries' => 'total_beneficiaries', 'Services' => 'services'],
            'conference' => ['Participants' => 'total_participants', 'Conferences' => 'conferences'],
        ];
        foreach ($series as $module => $metrics) {
            if (! in_array($module, $report['sections'], true)) {
                continue;
            }
            $charts[$module] = ['type' => 'line', 'labels' => $buckets->values()->all(), 'datasets' => collect($metrics)->map(fn ($m, $label) => [
                'label' => $label, 'data' => $buckets->keys()->map(fn ($k) => $report[$module]['by_bucket'][$k][$m] ?? 0)->all(),
            ])->values()->all()];
        }

        return $charts;
    }
}
