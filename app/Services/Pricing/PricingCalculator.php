<?php

namespace App\Services\Pricing;

use App\Enums\ConferencePackage;
use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HousekeepingDailyRecord;
use App\Models\PricingConfiguration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Applies a campus's approved prices to operational quantities.
 *
 * A price list is turned into "terms": each term multiplies a unit price by
 * a quantity taken from named form fields. The same terms are evaluated
 * here against a saved record and in the browser against the open form, so
 * the read-only totals staff see match what is stored.
 *
 * Term shape:
 *   key, label, unit, rate, kind (cost|revenue),
 *   quantity    – fields summed into the quantity (empty = one unit),
 *   multipliers – fields the quantity is multiplied by (e.g. number of days),
 *   group       – "breakdown" terms apply when any category figure was entered,
 *                 "overall" terms apply otherwise, null terms always apply,
 *   when        – conditions that must all hold: {field, values, negate} matches
 *                 a field value, {field, min, max} a numeric range (max null = open).
 */
class PricingCalculator
{
    private const BENEFICIARY_FIELDS = ['guests_served', 'ksg_staff_served', 'external_guests_served'];

    private const MEALS = ['breakfast' => 'breakfast_count', 'lunch' => 'lunch_count', 'dinner' => 'dinner_count', 'refreshments' => 'refreshments_count'];

    /** Meals a conference package already includes are charged only under venue hire. */
    private const MEALS_IN_PACKAGE = ['lunch', 'refreshments'];

    public function __construct(private PriceCatalogue $catalogue) {}

    /** The active price list of a campus and module that applies on a date. */
    public function applicableConfiguration(int $campusId, OperationalModule $module, Carbon $date): ?PricingConfiguration
    {
        return PricingConfiguration::query()
            ->forCampusModule($campusId, $module)
            ->effectiveOn($date)
            ->latest('effective_from')->latest('id')
            ->with('items')
            ->first();
    }

    /** Conferences are priced by their start date, daily records by their reporting date. */
    public function pricingDate(Model $record): ?Carbon
    {
        if ($record instanceof ConferenceRecord && $record->start_date) {
            return $record->start_date;
        }

        return $record->reporting_date;
    }

    /**
     * Prices and terms that apply to a record: the frozen snapshot once it
     * has been submitted, otherwise the campus's active list for its date.
     *
     * Room rates (housekeeping) are keyed by room category, then board
     * basis or "staff"; snapshots taken before room rates existed have none.
     *
     * @return array{configuration: array<string, mixed>, terms: array<int, array<string, mixed>>, rates: array<int, array<string, float>>|null, frozen: bool}|null
     */
    public function sheetFor(Model $record): ?array
    {
        if ($record->prices_frozen_at) {
            $snapshot = $record->pricing_snapshot;

            return $snapshot ? ['configuration' => $snapshot['configuration'], 'terms' => $snapshot['terms'], 'rates' => $snapshot['rates'] ?? null, 'frozen' => true] : null;
        }

        $date = $this->pricingDate($record);
        $configuration = $record->campus_id && $date
            ? $this->applicableConfiguration((int) $record->campus_id, OperationalModule::fromModel($record), $date)
            : null;

        return $configuration ? [
            'configuration' => $this->describe($configuration),
            'terms' => $this->terms($configuration),
            'rates' => $this->roomRates($configuration),
            'frozen' => false,
        ] : null;
    }

    /**
     * Room rates of a housekeeping price list: category id => basis => rate,
     * where basis is a board basis or PriceCatalogue::STAFF_RATE.
     *
     * @return array<int, array<string, float>>
     */
    public function roomRates(PricingConfiguration $configuration): array
    {
        $configuration->loadMissing('items');
        $rates = [];
        foreach ($configuration->items as $item) {
            if (preg_match('/^room:(\d+):(\w+)$/', $item->pricing_key, $match)) {
                $rates[(int) $match[1]][$match[2]] = (float) $item->unit_price;
            }
        }

        return $rates;
    }

    /**
     * Recalculate a record's projected amounts (does not save). Submitted
     * records keep the unit prices captured at submission. Accommodation
     * revenue is always the rates housekeepers entered per hostel.
     */
    public function apply(Model $record): void
    {
        $record->unsetRelation('participantCounts')->unsetRelation('mealCounts')->unsetRelation('hostelLines');
        $sheet = $this->sheetFor($record);

        if ($record instanceof HousekeepingDailyRecord && ($sheet === null || $sheet['rates'] !== null)) {
            $this->priceHostelLines($record, $sheet['rates'] ?? []);
        }

        if (! $sheet) {
            if (! $record->prices_frozen_at) {
                $record->forceFill(['pricing_configuration_id' => null, 'pricing_snapshot' => null, 'projected_cost' => null, 'projected_revenue' => null]);
            }
        } else {
            $lines = $this->evaluate($sheet['terms'], $this->quantities($record));
            $totals = $this->totals($sheet['terms'], $lines);

            $record->forceFill([
                'pricing_configuration_id' => $sheet['configuration']['id'],
                'pricing_snapshot' => ['configuration' => $sheet['configuration'], 'terms' => $sheet['terms'], 'lines' => $lines]
                    + ($record instanceof HousekeepingDailyRecord ? ['rates' => $sheet['rates']] : []),
                'projected_cost' => $totals['cost'],
                'projected_revenue' => $totals['revenue'],
            ]);
        }

        if ($record instanceof HousekeepingDailyRecord) {
            $record->forceFill(['projected_revenue' => $record->hostelRevenue()]);
        }
    }

    /**
     * Give each hostel line the campus rates of its room category: the board
     * basis rate for participant rooms and the staff rate for staff rooms.
     * Rates missing from the price list are left empty.
     *
     * @param  array<int, array<string, float>>  $rates
     */
    private function priceHostelLines(HousekeepingDailyRecord $record, array $rates): void
    {
        foreach ($record->hostelLines as $line) {
            $line->participant_rate = $rates[$line->category_id][$line->board_basis] ?? null;
            $line->staff_rate = $rates[$line->category_id][PriceCatalogue::STAFF_RATE] ?? null;
            $line->save();
        }
    }

    /** @return array{id: int, reference: string|null, effective_from: string, effective_to: string|null} */
    public function describe(PricingConfiguration $configuration): array
    {
        return [
            'id' => $configuration->id,
            'reference' => $configuration->reference,
            'effective_from' => $configuration->effective_from->toDateString(),
            'effective_to' => $configuration->effective_to?->toDateString(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function terms(PricingConfiguration $configuration): array
    {
        $configuration->loadMissing('items');
        $items = $configuration->items->keyBy('pricing_key');
        $rate = fn (string $key, ?string $fallback = null): float => (float) ($items[$key]->unit_price ?? ($fallback ? ($items[$fallback]->unit_price ?? 0) : 0));
        $fixed = $this->catalogue->items($configuration->module)->whereNull('category_id')->keyBy('key');
        $term = fn (string $key, array $quantity, array $extra = []) => array_merge([
            'key' => $key,
            'label' => $items[$key]->label ?? $fixed[$key]['label'] ?? $key,
            'unit' => $items[$key]->unit ?? $fixed[$key]['unit'] ?? 'per_person',
            'rate' => $rate($key),
            'kind' => $this->catalogue->kind($configuration->module, $key),
            'quantity' => $quantity,
            'multipliers' => [],
            'group' => null,
            'when' => null,
        ], $extra);

        $categories = $this->catalogue->categoryItems($configuration->module);
        $fallback = $this->catalogue->fallbackKey($configuration->module);
        $categoryTerm = function (array $category, array $quantity, array $extra = []) use ($items, $rate, $fallback, $term) {
            $priced = isset($items[$category['key']]);

            return $term($category['key'], $quantity, array_merge([
                'label' => $category['label'],
                'unit' => $priced ? $items[$category['key']]->unit : $category['unit'],
                'rate' => $rate($category['key'], $fallback),
            ], $extra));
        };

        // Optional prices left blank (e.g. no meal charge) do not apply at all.
        $unpricedOptional = $this->catalogue->items($configuration->module)
            ->where('category_id', null)->where('required', false)->pluck('key')
            ->reject(fn (string $key) => isset($items[$key]))->all();

        $terms = match ($configuration->module) {
            OperationalModule::Catering => [
                $term('paid_staff', ['paid_staff']),
                $term('unpaid_staff', ['unpaid_staff']),
                ...$categories->map(fn (array $c) => $categoryTerm($c, ['participants['.$c['category_id'].']'], ['group' => 'breakdown']))->all(),
                $term('other_participants', ['other_participants'], ['group' => 'overall']),
                // Meal charges per serving to paid staff and other participants.
                ...collect(PriceCatalogue::MEALS)->keys()->map(fn (string $meal) => $term($meal,
                    array_map(fn (string $group) => "meals[{$meal}][{$group}]", PriceCatalogue::CHARGED_MEAL_GROUPS)))->all(),
            ],
            // Room rates are entered per hostel on the daily report; the price list only costs the occupied rooms.
            OperationalModule::Housekeeping => [
                $term('operational_cost', ['rooms_occupied']),
            ],
            OperationalModule::Hospitality => [
                ...$categories->map(function (array $c) use ($categoryTerm, $items) {
                    $perService = ($items[$c['key']]->unit ?? null) === 'per_service';

                    return $categoryTerm($c, $perService ? [] : self::BENEFICIARY_FIELDS, [
                        'unit' => $perService ? 'per_service' : 'per_beneficiary',
                        'when' => [['field' => 'category_id', 'values' => [(string) $c['category_id']], 'negate' => false]],
                    ]);
                })->all(),
                $term('default_service', self::BENEFICIARY_FIELDS, [
                    'when' => [['field' => 'category_id', 'values' => $categories->map(fn ($c) => (string) $c['category_id'])->values()->all(), 'negate' => true]],
                ]),
            ],
            OperationalModule::Conference => $this->conferenceTerms($term),
        };

        return array_values(array_filter($terms, fn (array $t) => ! in_array($t['key'], $unpricedOptional, true)));
    }

    /**
     * Evaluate terms against quantities (field name => number).
     *
     * @param  array<int, array<string, mixed>>  $terms
     * @param  array<string, int|float|string|null>  $quantities
     * @return array<int, array{key: string, label: string, unit: string, rate: float, kind: string, quantity: float, amount: float}>
     */
    public function evaluate(array $terms, array $quantities): array
    {
        $breakdownUsed = collect($terms)->where('group', 'breakdown')
            ->contains(fn (array $t) => collect($t['quantity'])->contains(fn (string $field) => ($quantities[$field] ?? null) !== null));

        $lines = [];
        foreach ($terms as $term) {
            if (($term['group'] === 'breakdown' && ! $breakdownUsed) || ($term['group'] === 'overall' && $breakdownUsed)) {
                continue;
            }
            if (! $this->conditionsHold($term['when'], $quantities)) {
                continue;
            }

            $quantity = $term['quantity'] === [] ? 1.0 : (float) collect($term['quantity'])->sum(fn (string $f) => (float) ($quantities[$f] ?? 0));
            foreach ($term['multipliers'] as $multiplier) {
                $quantity *= (float) ($quantities[$multiplier] ?? 0);
            }
            if ($quantity <= 0) {
                continue;
            }

            $lines[] = [
                'key' => $term['key'],
                'label' => $term['label'],
                'unit' => $term['unit'],
                'rate' => (float) $term['rate'],
                'kind' => $term['kind'],
                'quantity' => $quantity,
                'amount' => round($quantity * (float) $term['rate'], 2),
            ];
        }

        return $lines;
    }

    /**
     * Conference charges under the charge sheet: a per-participant day
     * package, or hall hire by group size with meals per serving. Breakfast
     * is part of the residential bed-and-breakfast package.
     *
     * @return array<int, array<string, mixed>>
     */
    private function conferenceTerms(\Closure $term): array
    {
        $package = fn (ConferencePackage $p) => ['field' => 'conference_package', 'values' => [$p->value], 'negate' => false];
        $participants = ['ksg_participants', 'external_participants'];
        $catering = ['field' => 'catering_required', 'values' => ['1'], 'negate' => false];
        $residential = ['field' => 'accommodation_required', 'values' => ['1'], 'negate' => false];

        $meals = collect(self::MEALS)->map(fn (string $field, string $key) => $term($key, [$field], ['when' => array_values(array_filter([
            $catering,
            in_array($key, self::MEALS_IN_PACKAGE, true) ? $package(ConferencePackage::VenueHire) : null,
            $key === 'breakfast' ? ['negate' => true] + $residential : null,
        ]))]))->values()->all();

        return [
            $term('full_day_package', $participants, ['multipliers' => ['calc_days'], 'when' => [$package(ConferencePackage::FullDay)]]),
            $term('half_day_package', $participants, ['multipliers' => ['calc_days'], 'when' => [$package(ConferencePackage::HalfDay)]]),
            ...collect(PriceCatalogue::VENUE_BANDS)->map(fn (array $band, string $key) => $term($key, [], [
                'multipliers' => ['calc_days'],
                'when' => [$package(ConferencePackage::VenueHire), ['field' => 'calc_participants', 'min' => $band[0], 'max' => $band[1]]],
            ]))->values()->all(),
            $term('accommodation', ['rooms_required'], ['multipliers' => ['calc_nights'], 'when' => [$residential]]),
            ...$meals,
            $term('conference_cost', $participants, ['multipliers' => ['calc_days']]),
        ];
    }

    /**
     * Whether every condition of a term holds. Older snapshots store a
     * single condition object instead of a list.
     *
     * @param  array<int, array<string, mixed>>|array<string, mixed>|null  $conditions
     * @param  array<string, int|float|string|null>  $quantities
     */
    private function conditionsHold(?array $conditions, array $quantities): bool
    {
        if (! $conditions) {
            return true;
        }
        if (isset($conditions['field'])) {
            $conditions = [$conditions];
        }

        foreach ($conditions as $condition) {
            $value = $quantities[$condition['field']] ?? '';
            $matches = array_key_exists('values', $condition)
                ? in_array((string) $value, $condition['values'], true)
                : (float) $value >= $condition['min'] && ($condition['max'] === null || (float) $value <= $condition['max']);

            if ($matches === (bool) ($condition['negate'] ?? false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cost and revenue totals; null for a kind the module's prices do not produce.
     *
     * @param  array<int, array<string, mixed>>  $terms
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{cost: float|null, revenue: float|null}
     */
    public function totals(array $terms, array $lines): array
    {
        $kinds = collect($terms)->pluck('kind')->unique();
        $sum = fn (string $kind) => $kinds->contains($kind) ? round((float) collect($lines)->where('kind', $kind)->sum('amount'), 2) : null;

        return ['cost' => $sum('cost'), 'revenue' => $sum('revenue')];
    }

    /**
     * Quantities a record provides to its terms, keyed like the form fields.
     *
     * @return array<string, int|float|string|null>
     */
    public function quantities(Model $record): array
    {
        return match (OperationalModule::fromModel($record)) {
            OperationalModule::Catering => $this->cateringQuantities($record),
            OperationalModule::Housekeeping => $this->housekeepingQuantities($record),
            OperationalModule::Hospitality => collect(self::BENEFICIARY_FIELDS)->mapWithKeys(fn ($f) => [$f => (int) $record->{$f}])->all()
                + ['category_id' => $record->category_id],
            OperationalModule::Conference => $this->conferenceQuantities($record),
        };
    }

    /**
     * Estimate the financial effect of a price list: the campus's records
     * from the last $days days priced with the list it replaces and with it.
     *
     * @return array{baseline: PricingConfiguration|null, records: int, from: Carbon, to: Carbon, current: array{cost: float|null, revenue: float|null}|null, proposed: array{cost: float|null, revenue: float|null}}
     */
    public function impact(PricingConfiguration $proposed, int $days = 30): array
    {
        $baseline = $this->baselineFor($proposed);
        $from = today()->subDays($days);
        $to = today()->subDay();

        $class = $proposed->module->modelClass();
        $records = $class::query()
            ->where('campus_id', $proposed->campus_id)
            ->completed()
            ->betweenDates($from, $to)
            ->with(match ($proposed->module) {
                OperationalModule::Catering => ['participantCounts', 'mealCounts'],
                default => [],
            })
            ->get();

        $proposedTerms = $this->terms($proposed);
        $baselineTerms = $baseline ? $this->terms($baseline) : null;
        $current = ['cost' => null, 'revenue' => null];
        $new = ['cost' => null, 'revenue' => null];

        foreach ($records as $record) {
            $quantities = $this->quantities($record);
            $new = $this->addTotals($new, $this->totals($proposedTerms, $this->evaluate($proposedTerms, $quantities)));
            if ($baselineTerms) {
                $current = $this->addTotals($current, $this->totals($baselineTerms, $this->evaluate($baselineTerms, $quantities)));
            }
        }

        return [
            'baseline' => $baseline,
            'records' => $records->count(),
            'from' => $from,
            'to' => $to,
            'current' => $baseline ? $current : null,
            'proposed' => $new,
        ];
    }

    /** The price list a configuration replaces (or replaced, once active). */
    public function baselineFor(PricingConfiguration $configuration): ?PricingConfiguration
    {
        $date = $configuration->status === PricingStatus::Active
            ? $configuration->effective_from->copy()->subDay()
            : $configuration->effective_from->copy();

        $query = fn (Carbon $on) => PricingConfiguration::query()
            ->forCampusModule($configuration->campus_id, $configuration->module)
            ->whereKeyNot($configuration->id)
            ->effectiveOn($on)
            ->latest('effective_from')->latest('id')
            ->with('items')
            ->first();

        return $query($date) ?? ($configuration->status === PricingStatus::Active ? null : $query(today()));
    }

    /** @return array<string, int|null> */
    private function cateringQuantities(CateringDailyRecord $record): array
    {
        $quantities = [
            'paid_staff' => (int) $record->paid_staff,
            'unpaid_staff' => (int) $record->unpaid_staff,
            'other_participants' => (int) $record->other_participants,
        ];
        foreach ($record->participantCounts as $count) {
            $quantities['participants['.$count->category_id.']'] = (int) $count->participants;
        }
        foreach ($record->mealCounts as $count) {
            foreach (PriceCatalogue::CHARGED_MEAL_GROUPS as $group) {
                $quantities["meals[{$count->meal}][{$group}]"] = (int) $count->{$group};
            }
        }

        return $quantities;
    }

    /** @return array<string, int> */
    private function housekeepingQuantities(HousekeepingDailyRecord $record): array
    {
        return ['rooms_occupied' => (int) $record->rooms_occupied];
    }

    /** @return array<string, int|string> */
    private function conferenceQuantities(ConferenceRecord $record): array
    {
        $days = (int) $record->number_of_days;
        $quantities = [
            'conference_package' => ($record->conference_package ?? ConferencePackage::FullDay)->value,
            'ksg_participants' => (int) $record->ksg_participants,
            'external_participants' => (int) $record->external_participants,
            'calc_participants' => (int) $record->ksg_participants + (int) $record->external_participants,
            'rooms_required' => (int) $record->rooms_required,
            'calc_days' => $days,
            // Accommodation nights: one fewer than the conference days, at least one.
            'calc_nights' => $days > 0 ? max(1, $days - 1) : 0,
            'accommodation_required' => $record->accommodation_required ? '1' : '0',
            'catering_required' => $record->catering_required ? '1' : '0',
        ];
        foreach (self::MEALS as $field) {
            $quantities[$field] = (int) $record->{$field};
        }

        return $quantities;
    }

    /**
     * @param  array{cost: float|null, revenue: float|null}  $sum
     * @param  array{cost: float|null, revenue: float|null}  $add
     * @return array{cost: float|null, revenue: float|null}
     */
    private function addTotals(array $sum, array $add): array
    {
        foreach (['cost', 'revenue'] as $kind) {
            if ($add[$kind] !== null) {
                $sum[$kind] = round(($sum[$kind] ?? 0) + $add[$kind], 2);
            }
        }

        return $sum;
    }
}
