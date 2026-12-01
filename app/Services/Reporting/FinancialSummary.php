<?php

namespace App\Services\Reporting;

use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Volumes, projected revenues and costs of every module side by side, one
 * column per day, week, month or quarter of the period plus a total. Amounts are the
 * ones calculated from campus prices when each record was saved, so the
 * summary always adds up to the module sections and the records.
 */
class FinancialSummary
{
    public const UNITS = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'quarter' => 'Quarterly'];

    /**
     * Rows: key => [label, group]. Group decides the heading and formatting.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const ROWS = [
        'bed_nights' => ['Accommodation – no. of bed-nights', 'volume'],
        'conference_participants' => ['Conference – no. of participants', 'volume'],
        'programme_participants' => ['Programmes – no. of participants', 'volume'],
        'participants_fed' => ['Catering – no. of participants fed', 'volume'],
        'revenue_accommodation' => ['Revenues – accommodation', 'revenue'],
        'revenue_catering' => ['Revenues – catering', 'revenue'],
        'revenue_conference' => ['Revenues – conference', 'revenue'],
        'revenue_total' => ['Total revenue', 'revenue'],
        'cost_food' => ['Food cost', 'cost'],
        'cost_housekeeping' => ['Housekeeping costs', 'cost'],
        'cost_conference' => ['Conference costs', 'cost'],
        'cost_hospitality' => ['Hospitality costs (incl. additional costs)', 'cost'],
        'cost_total' => ['Total costs', 'cost'],
        'net' => ['Net (revenue less costs)', 'net'],
    ];

    /**
     * @param  array<int>  $campusIds
     * @return array{unit: string, unit_label: string, buckets: array<string, string>, rows: array<string, array{label: string, group: string, money: bool, values: array<string, float|int>, total: float|int}>, unpriced: int}
     */
    public function build(ReportingPeriod $period, array $campusIds, ?string $unit = null): array
    {
        $unit = $this->unit($period, $unit);
        $buckets = $period->bucketsBy($unit);
        $values = collect(self::ROWS)->map(fn () => $buckets->map(fn () => 0.0)->all())->all();
        $unpriced = 0;

        $add = function (string $row, Carbon $date, mixed $amount) use (&$values, $period, $unit) {
            $key = $period->bucketKeyBy($unit, $date);
            if (isset($values[$row][$key])) {
                $values[$row][$key] += (float) $amount;
            }
        };

        foreach ($this->records(HousekeepingDailyRecord::class, $period, $campusIds, ['rooms_occupied']) as $r) {
            $add('bed_nights', $r->reporting_date, $r->rooms_occupied);
            $add('revenue_accommodation', $r->reporting_date, $r->projected_revenue);
            $add('cost_housekeeping', $r->reporting_date, $r->projected_cost);
            $unpriced += (int) $r->unpriced;
        }

        foreach ($this->records(CateringDailyRecord::class, $period, $campusIds, ['total_participants']) as $r) {
            $add('participants_fed', $r->reporting_date, $r->total_participants);
            $add('revenue_catering', $r->reporting_date, $r->projected_revenue);
            $add('cost_food', $r->reporting_date, $r->projected_cost);
            $unpriced += (int) $r->unpriced;
        }

        foreach ($this->records(HospitalityRecord::class, $period, $campusIds, ['additional_costs']) as $r) {
            $add('cost_hospitality', $r->reporting_date, (float) $r->projected_cost + (float) $r->additional_costs);
            $unpriced += (int) $r->unpriced;
        }

        $programmes = config('ksg.reports.programme_categories', []);
        foreach ($this->conferences($period, $campusIds) as $r) {
            $date = $r->start_date ?? $r->reporting_date;
            $add(in_array($r->category?->name, $programmes, true) ? 'programme_participants' : 'conference_participants', $date, $r->total_participants);
            $add('revenue_conference', $date, $r->projected_revenue);
            $add('cost_conference', $date, $r->projected_cost);
            $unpriced += (int) $r->unpriced;
        }

        foreach ($buckets->keys() as $key) {
            $values['revenue_total'][$key] = $values['revenue_accommodation'][$key] + $values['revenue_catering'][$key] + $values['revenue_conference'][$key];
            $values['cost_total'][$key] = $values['cost_food'][$key] + $values['cost_housekeeping'][$key] + $values['cost_conference'][$key] + $values['cost_hospitality'][$key];
            $values['net'][$key] = $values['revenue_total'][$key] - $values['cost_total'][$key];
        }

        $rows = collect(self::ROWS)->map(function (array $row, string $key) use ($values) {
            $money = $row[1] !== 'volume';
            $cells = array_map(fn (float $v) => $this->number($v, $money), $values[$key]);

            return ['label' => $row[0], 'group' => $row[1], 'money' => $money, 'values' => $cells, 'total' => $this->number(array_sum($values[$key]), $money)];
        })->all();

        return ['unit' => $unit, 'unit_label' => self::UNITS[$unit], 'buckets' => $buckets->all(), 'rows' => $rows, 'unpriced' => $unpriced];
    }

    /** The requested unit, or the period's default; day columns are limited to two months. */
    public function unit(ReportingPeriod $period, ?string $unit): string
    {
        if (! array_key_exists((string) $unit, self::UNITS) || ($unit === 'day' && $period->dayCount() > 62)) {
            return $period->defaultBreakdown();
        }

        return $unit;
    }

    /**
     * Completed daily records with their projected amounts and whether prices applied.
     *
     * @param  class-string  $class
     * @param  array<int, string>  $columns
     */
    private function records(string $class, ReportingPeriod $period, array $campusIds, array $columns): Collection
    {
        return $class::query()
            ->completed()->forCampuses($campusIds)->betweenDates($period->from, $period->to)
            ->select(array_merge(['reporting_date', 'projected_revenue', 'projected_cost'], $columns))
            ->selectRaw('case when pricing_snapshot is null then 1 else 0 end as unpriced')
            ->get();
    }

    /** Conferences count in the period they start, like the conference report. */
    private function conferences(ReportingPeriod $period, array $campusIds): Collection
    {
        return ConferenceRecord::query()
            ->completed()->notCancelled()->forCampuses($campusIds)
            ->whereRaw('COALESCE(start_date, reporting_date) BETWEEN ? AND ?', [$period->from->toDateString(), $period->to->toDateString()])
            ->select(['id', 'reporting_date', 'start_date', 'category_id', 'total_participants', 'projected_revenue', 'projected_cost'])
            ->selectRaw('case when pricing_snapshot is null then 1 else 0 end as unpriced')
            ->with('category:id,name')
            ->get();
    }

    private function number(float $value, bool $money): int|float
    {
        return $money ? round($value, 2) : (int) round($value);
    }
}
