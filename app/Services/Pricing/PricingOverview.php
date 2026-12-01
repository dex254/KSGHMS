<?php

namespace App\Services\Pricing;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\PricingConfiguration;
use App\Services\Reporting\ReportingPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Management oversight of campus pricing: what applies where, how campuses
 * differ, and the projected costs and revenue calculated from the prices.
 */
class PricingOverview
{
    public function __construct(private PriceCatalogue $catalogue) {}

    /**
     * Current and next scheduled price list for every campus and module.
     *
     * @param  Collection<int, Campus>  $campuses
     * @return array<int, array<string, array{current: PricingConfiguration|null, scheduled: PricingConfiguration|null}>>
     */
    public function matrix(Collection $campuses): array
    {
        $current = PricingConfiguration::query()->whereIn('campus_id', $campuses->pluck('id'))->effectiveOn(today())
            ->orderBy('effective_from')->get()->keyBy(fn (PricingConfiguration $c) => $c->campus_id.'|'.$c->module->value);
        $scheduled = PricingConfiguration::query()->whereIn('campus_id', $campuses->pluck('id'))->upcoming()
            ->orderByDesc('effective_from')->get()->keyBy(fn (PricingConfiguration $c) => $c->campus_id.'|'.$c->module->value);

        $matrix = [];
        foreach ($campuses as $campus) {
            foreach (OperationalModule::cases() as $module) {
                $key = $campus->id.'|'.$module->value;
                $matrix[$campus->id][$module->value] = ['current' => $current[$key] ?? null, 'scheduled' => $scheduled[$key] ?? null];
            }
        }

        return $matrix;
    }

    /**
     * Current unit price of every pricing category at every campus, with the
     * lowest and highest price and the spread between them. Without the
     * fallback, unpriced categories show no price instead of the default rate.
     *
     * @param  Collection<int, Campus>  $campuses
     * @return Collection<int, array{key: string, label: string, unit: string, prices: array<int, float|null>, min: float|null, max: float|null, spread: float|null}>
     */
    public function comparison(OperationalModule $module, Collection $campuses, ?Carbon $date = null, bool $withFallback = true): Collection
    {
        $lists = PricingConfiguration::query()->whereIn('campus_id', $campuses->pluck('id'))
            ->where('module', $module->value)->effectiveOn($date ?? today())->with('items')
            ->orderBy('effective_from')->get()->keyBy('campus_id');
        $fallback = $withFallback ? $this->catalogue->fallbackKey($module) : null;

        return $this->catalogue->items($module)->map(function (array $item) use ($lists, $campuses, $fallback) {
            $prices = $campuses->mapWithKeys(function (Campus $campus) use ($lists, $item, $fallback) {
                $list = $lists[$campus->id] ?? null;
                if (! $list) {
                    return [$campus->id => null];
                }
                $rates = $list->rates();

                return [$campus->id => $rates[$item['key']] ?? ($item['category_id'] && $fallback ? ($rates[$fallback] ?? null) : null)];
            })->all();
            $known = collect($prices)->filter(fn ($p) => $p !== null);

            return $item + [
                'prices' => $prices,
                'min' => $known->isEmpty() ? null : (float) $known->min(),
                'max' => $known->isEmpty() ? null : (float) $known->max(),
                'spread' => $known->count() > 1 ? round((float) $known->max() - (float) $known->min(), 2) : null,
            ];
        });
    }

    /**
     * Projected cost and revenue of submitted records, per campus and module.
     *
     * @param  array<int>  $campusIds
     * @return array<int, array<string, array{records: int, unpriced: int, cost: float, revenue: float}>>
     */
    public function financials(ReportingPeriod $period, array $campusIds): array
    {
        $result = [];

        foreach (OperationalModule::cases() as $module) {
            $class = $module->modelClass();
            $rows = $class::query()
                ->forCampuses($campusIds)->completed()->betweenDates($period->from, $period->to)
                ->groupBy('campus_id')
                ->selectRaw('campus_id, count(*) as records, sum(case when pricing_snapshot is null then 1 else 0 end) as unpriced, coalesce(sum(projected_cost), 0) as cost, coalesce(sum(projected_revenue), 0) as revenue')
                ->toBase()->get();

            foreach ($rows as $row) {
                $result[(int) $row->campus_id][$module->value] = [
                    'records' => (int) $row->records,
                    'unpriced' => (int) $row->unpriced,
                    'cost' => (float) $row->cost,
                    'revenue' => (float) $row->revenue,
                ];
            }
        }

        return $result;
    }
}
