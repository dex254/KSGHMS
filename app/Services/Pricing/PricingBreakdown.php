<?php

namespace App\Services\Pricing;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\PricingConfiguration;
use App\Services\Reporting\ReportingPeriod;
use Illuminate\Support\Collection;

/**
 * What each price earned or cost: the calculated lines stored on submitted
 * records, added up per pricing item (and per campus). Because the lines
 * are the ones saved with each record, the breakdown always adds up to the
 * projected amounts in reports.
 */
class PricingBreakdown
{
    /**
     * A module's pricing items across campuses for a period.
     *
     * @param  Collection<int, Campus>  $campuses
     * @return array{rows: array<int, array<string, mixed>>, campuses: Collection<int, Campus>, totals: array{cost: float, revenue: float}, records: int}
     */
    public function forPeriod(OperationalModule $module, ReportingPeriod $period, Collection $campuses): array
    {
        $class = $module->modelClass();
        $query = $class::query()->completed()->forCampuses($campuses->pluck('id')->all())->whereNotNull('pricing_snapshot');
        $module === OperationalModule::Conference
            ? $query->whereRaw('COALESCE(start_date, reporting_date) BETWEEN ? AND ?', [$period->from->toDateString(), $period->to->toDateString()])->notCancelled()
            : $query->betweenDates($period->from, $period->to);

        return $this->aggregate($query->get(['id', 'campus_id', 'pricing_snapshot']), $campuses);
    }

    /**
     * Every submitted record priced with one price list.
     *
     * @return array{rows: array<int, array<string, mixed>>, campuses: Collection<int, Campus>, totals: array{cost: float, revenue: float}, records: int}
     */
    public function forConfiguration(PricingConfiguration $configuration): array
    {
        $class = $configuration->module->modelClass();
        $records = $class::query()->completed()->where('pricing_configuration_id', $configuration->id)
            ->whereNotNull('pricing_snapshot')->get(['id', 'campus_id', 'pricing_snapshot']);

        return $this->aggregate($records, collect([$configuration->campus]));
    }

    /**
     * @param  Collection<int, Campus>  $campuses
     * @return array{rows: array<int, array<string, mixed>>, campuses: Collection<int, Campus>, totals: array{cost: float, revenue: float}, records: int}
     */
    private function aggregate(Collection $records, Collection $campuses): array
    {
        $rows = [];
        $totals = ['cost' => 0.0, 'revenue' => 0.0];

        foreach ($records as $record) {
            foreach ($record->pricing_snapshot['lines'] ?? [] as $line) {
                $row = &$rows[$line['key']];
                $row ??= ['key' => $line['key'], 'label' => $line['label'], 'unit' => $line['unit'], 'kind' => $line['kind'],
                    'records' => 0, 'quantity' => 0.0, 'amount' => 0.0, 'rates' => [], 'by_campus' => []];
                $row['records']++;
                $row['quantity'] += (float) $line['quantity'];
                $row['amount'] += (float) $line['amount'];
                $row['rates'][] = (float) $line['rate'];
                $row['by_campus'][$record->campus_id] = ($row['by_campus'][$record->campus_id] ?? 0) + (float) $line['amount'];
                $totals[$line['kind']] += (float) $line['amount'];
                unset($row);
            }
        }

        $rows = collect($rows)->map(fn (array $row) => array_merge($row, [
            'quantity' => round($row['quantity'], 2),
            'amount' => round($row['amount'], 2),
            'min_rate' => min($row['rates']),
            'max_rate' => max($row['rates']),
            // Weighted average price actually applied.
            'average_rate' => $row['quantity'] > 0 ? round($row['amount'] / $row['quantity'], 2) : 0.0,
        ]))->sortBy([['kind', 'desc'], ['amount', 'desc']])->values()->all();

        return ['rows' => $rows, 'campuses' => $campuses, 'totals' => array_map(fn ($v) => round($v, 2), $totals), 'records' => $records->count()];
    }
}
