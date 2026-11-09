<?php

namespace App\Services\Reporting;

use App\Enums\ComplianceStatus;
use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Services\Records\Calculations;
use App\Services\Records\RecordDeadline;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out, for every campus, module and day, whether a required
 * submission was made, and aggregates compliance by counting actual
 * required submissions (never by averaging daily percentages).
 */
class ComplianceEngine
{
    public function __construct(private RecordDeadline $deadline) {}

    /**
     * @param  Collection<int, Campus>  $campuses
     * @param  array<int, OperationalModule>|null  $modules
     * @return array{
     *     modules: array<int, OperationalModule>,
     *     days: Collection<int, Carbon>,
     *     cells: array<int, array<string, array<string, ComplianceStatus>>>,
     *     by_campus: array<int, array<string, mixed>>,
     *     by_campus_module: array<int, array<string, array<string, mixed>>>,
     *     by_module: array<string, array<string, mixed>>,
     *     by_bucket: array<string, array<string, mixed>>,
     *     overall: array<string, mixed>,
     * }
     */
    public function evaluate(ReportingPeriod $period, Collection $campuses, ?array $modules = null): array
    {
        $modules ??= OperationalModule::cases();
        $campuses = EloquentCollection::make($campuses->all())->loadMissing('reportingRequirements');
        $days = $period->days();
        $campusIds = $campuses->pluck('id')->all();

        $cells = [];
        $tallies = ['campus' => [], 'campus_module' => [], 'module' => [], 'bucket' => [], 'overall' => $this->emptyTally()];

        foreach ($modules as $module) {
            $records = $this->recordsByCampusAndDate($module, $period, $campusIds);

            foreach ($campuses as $campus) {
                $requirement = $campus->requirementFor($module);

                foreach ($days as $day) {
                    $key = $day->toDateString();
                    $status = $this->statusFor($campus, $day, $requirement, $records[$campus->id][$key] ?? collect());
                    $cells[$campus->id][$module->value][$key] = $status;

                    foreach ([
                        ['campus', $campus->id],
                        ['campus_module', $campus->id.'|'.$module->value],
                        ['module', $module->value],
                        ['bucket', $period->bucketKey($day)],
                    ] as [$group, $groupKey]) {
                        $tallies[$group][$groupKey] = $this->tally($tallies[$group][$groupKey] ?? $this->emptyTally(), $status);
                    }
                    $tallies['overall'] = $this->tally($tallies['overall'], $status);
                }
            }
        }

        $byCampusModule = [];
        foreach ($tallies['campus_module'] as $key => $tally) {
            [$campusId, $module] = explode('|', $key);
            $byCampusModule[(int) $campusId][$module] = $this->finalise($tally);
        }

        return [
            'modules' => $modules,
            'days' => $days,
            'cells' => $cells,
            'by_campus' => array_map(fn ($t) => $this->finalise($t), $tallies['campus']),
            'by_campus_module' => $byCampusModule,
            'by_module' => array_map(fn ($t) => $this->finalise($t), $tallies['module']),
            'by_bucket' => array_map(fn ($t) => $this->finalise($t), $tallies['bucket']),
            'overall' => $this->finalise($tallies['overall']),
        ];
    }

    /**
     * Status of one campus/module/day.
     *
     * @param  Collection<int, object>  $records
     */
    public function statusFor(Campus $campus, Carbon $day, $requirement, Collection $records): ComplianceStatus
    {
        if (! $requirement || ! $requirement->appliesOn($day)
            || ($campus->deactivated_at && $campus->deactivated_at->startOfDay()->lte($day))) {
            return ComplianceStatus::NotApplicable;
        }

        $completed = $records->filter(fn ($r) => in_array($r->status, RecordStatus::completedValues(), true));

        if ($completed->isNotEmpty()) {
            return match (true) {
                $completed->contains(fn ($r) => (bool) $r->is_late) => ComplianceStatus::SubmittedLate,
                $completed->contains(fn ($r) => $r->amended_at !== null) => ComplianceStatus::Amended,
                $completed->contains(fn ($r) => $r->locked_at !== null) => ComplianceStatus::Locked,
                default => ComplianceStatus::Submitted,
            };
        }

        if (! $this->deadline->hasPassed($day)) {
            return ComplianceStatus::NotYetDue;
        }

        return $records->isNotEmpty() ? ComplianceStatus::Incomplete : ComplianceStatus::Missing;
    }

    /** @return array<int, array<string, Collection<int, object>>> */
    private function recordsByCampusAndDate(OperationalModule $module, ReportingPeriod $period, array $campusIds): array
    {
        $class = $module->modelClass();

        return $class::query()
            ->toBase()
            ->select(['campus_id', 'reporting_date', 'status', 'is_late', 'locked_at', 'amended_at'])
            ->whereIn('campus_id', $campusIds)
            ->whereBetween('reporting_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->get()
            ->groupBy('campus_id')
            ->map(fn (Collection $rows) => $rows->groupBy(fn ($r) => substr((string) $r->reporting_date, 0, 10)))
            ->all();
    }

    private function emptyTally(): array
    {
        return array_fill_keys(array_map(fn ($c) => $c->value, ComplianceStatus::cases()), 0);
    }

    private function tally(array $tally, ComplianceStatus $status): array
    {
        $tally[$status->value]++;

        return $tally;
    }

    /** @return array<string, mixed> */
    private function finalise(array $tally): array
    {
        $required = 0;
        $complete = 0;
        foreach (ComplianceStatus::cases() as $status) {
            $required += $status->isRequired() ? $tally[$status->value] : 0;
            $complete += $status->isComplete() ? $tally[$status->value] : 0;
        }

        $percentage = $required > 0 ? Calculations::percentage($complete, $required, 1) : null;

        return [
            'counts' => $tally,
            'required' => $required,
            'complete' => $complete,
            'missing' => $tally[ComplianceStatus::Missing->value],
            'late' => $tally[ComplianceStatus::SubmittedLate->value],
            'incomplete' => $tally[ComplianceStatus::Incomplete->value],
            'percentage' => $percentage,
            'indicator' => match (true) {
                $required === 0 => 'grey',
                $complete === $required && $tally[ComplianceStatus::SubmittedLate->value] === 0 => 'green',
                $percentage < 50 => 'red',
                default => 'amber',
            },
        ];
    }
}
