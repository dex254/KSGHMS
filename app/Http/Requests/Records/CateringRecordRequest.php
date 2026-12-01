<?php

namespace App\Http\Requests\Records;

use App\Enums\OperationalModule;
use App\Services\Pricing\PriceCatalogue;

/**
 * People fed per group, and the meals served to each group. Meals are
 * charged per serving at the campus meal charges.
 */
class CateringRecordRequest extends OperationalRecordRequest
{
    /** Groups meals are counted for, with their people-fed field. */
    public const MEAL_GROUPS = ['paid_staff' => 'paid KSG staff', 'unpaid_staff' => 'unpaid KSG staff', 'other_participants' => 'other participants'];

    /** Meals each person has at most once a day, so servings cannot exceed the people fed. */
    private const ONCE_A_DAY = ['breakfast' => ['breakfast_standard', 'breakfast_executive'], 'lunch' => ['lunch'], 'dinner' => ['dinner']];

    public static function module(): OperationalModule
    {
        return OperationalModule::Catering;
    }

    public static function fieldRules(bool $submit): array
    {
        $count = [$submit ? 'required' : 'nullable', 'integer', 'min:0', 'max:1000000'];

        return [
            'department' => ['nullable', 'string', 'max:255'],
            'paid_staff' => $count,
            'unpaid_staff' => $count,
            'other_participants' => $count,
            'participants' => ['nullable', 'array'],
            'participants.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'meals' => ['nullable', 'array:'.implode(',', array_keys(PriceCatalogue::MEALS))],
            'meals.*' => ['array:'.implode(',', array_keys(self::MEAL_GROUPS))],
            'meals.*.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // When participant categories are used, "other participants" is their sum.
        $breakdown = collect($this->input('participants', []))->filter(fn ($v) => $v !== null && $v !== '');
        if ($breakdown->isNotEmpty() && $breakdown->every(fn ($v) => is_numeric($v) && $v >= 0)) {
            $this->merge(['other_participants' => (int) $breakdown->sum()]);
        }
    }

    public static function consistencyErrors(array $data): array
    {
        $errors = [];
        foreach (self::ONCE_A_DAY as $meal => $keys) {
            foreach (self::MEAL_GROUPS as $group => $label) {
                $served = collect($keys)->sum(fn (string $key) => (int) ($data['meals'][$key][$group] ?? 0));
                $fed = self::int($data, $group);
                if ($served > $fed) {
                    $errors["meals.{$keys[0]}.{$group}"] = ucfirst($meal)." servings to {$label} ({$served}) cannot exceed the {$fed} {$label} fed.";
                }
            }
        }

        return $errors;
    }

    /**
     * Meals with at least one serving entered.
     *
     * @return array<string, array{paid_staff: int, unpaid_staff: int, other_participants: int}>
     */
    public function mealServings(): array
    {
        return collect($this->validated('meals') ?? [])
            ->filter(fn (array $groups) => collect($groups)->contains(fn ($v) => $v !== null))
            ->map(fn (array $groups) => collect(self::MEAL_GROUPS)->mapWithKeys(fn ($label, $group) => [$group => (int) ($groups[$group] ?? 0)])->all())
            ->all();
    }

    /** @return array<int, int> category id => participants */
    public function participantBreakdown(): array
    {
        return collect($this->validated('participants') ?? [])
            ->filter(fn ($v) => $v !== null)
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
