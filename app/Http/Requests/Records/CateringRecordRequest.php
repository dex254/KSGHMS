<?php

namespace App\Http\Requests\Records;

use App\Enums\OperationalModule;

class CateringRecordRequest extends OperationalRecordRequest
{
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

    /** @return array<int, int> category id => participants */
    public function participantBreakdown(): array
    {
        return collect($this->validated('participants') ?? [])
            ->filter(fn ($v) => $v !== null)
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
