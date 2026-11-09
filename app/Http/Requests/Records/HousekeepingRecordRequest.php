<?php

namespace App\Http\Requests\Records;

use App\Enums\OperationalModule;
use Illuminate\Validation\Rule;

class HousekeepingRecordRequest extends OperationalRecordRequest
{
    private const FIGURES = ['total_rooms', 'rooms_out_of_service', 'rooms_occupied', 'rooms_slept_in'];

    public static function module(): OperationalModule
    {
        return OperationalModule::Housekeeping;
    }

    public static function fieldRules(bool $submit): array
    {
        $count = [$submit ? 'required' : 'nullable', 'integer', 'min:0', 'max:100000'];

        return [
            'housekeeper_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'total_rooms' => $count,
            'rooms_out_of_service' => $count,
            'rooms_occupied' => $count,
            'rooms_slept_in' => $count,
            'rooms' => ['nullable', 'array'],
            'rooms.*' => ['array'],
            'rooms.*.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'maintenance_issues' => ['nullable', 'string', 'max:5000'],
            'incidents' => ['nullable', 'string', 'max:5000'],
            'operational_notes' => ['nullable', 'string', 'max:5000'],
            'comments' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // When room categories are filled in, overall figures are their sums.
        $rows = collect($this->input('rooms', []))
            ->filter(fn ($row) => is_array($row) && collect($row)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty());

        if ($rows->isNotEmpty() && $rows->flatten()->filter(fn ($v) => $v !== null && $v !== '')->every(fn ($v) => is_numeric($v) && $v >= 0)) {
            $this->merge(collect(self::FIGURES)->mapWithKeys(fn ($f) => [$f => (int) $rows->sum(fn ($row) => (int) ($row[$f] ?? 0))])->all());
        }
    }

    public static function consistencyErrors(array $data): array
    {
        $errors = self::figureErrors($data, '');

        foreach ((array) ($data['rooms'] ?? []) as $categoryId => $row) {
            foreach (self::figureErrors((array) $row, "rooms.{$categoryId}.") as $field => $message) {
                $errors[$field] = $message;
            }
        }

        return $errors;
    }

    /** @return array<string, string> */
    private static function figureErrors(array $row, string $prefix): array
    {
        $total = self::int($row, 'total_rooms');
        $outOfService = self::int($row, 'rooms_out_of_service');
        $occupied = self::int($row, 'rooms_occupied');
        $sleptIn = self::int($row, 'rooms_slept_in');
        $available = $total - $outOfService;
        $errors = [];

        if ($outOfService > $total) {
            $errors[$prefix.'rooms_out_of_service'] = 'Rooms out of service cannot exceed the total rooms.';
        }
        if ($occupied > max(0, $available)) {
            $errors[$prefix.'rooms_occupied'] = 'Occupied rooms cannot exceed the available rooms ('.max(0, $available).').';
        }
        if ($sleptIn > $occupied) {
            $errors[$prefix.'rooms_slept_in'] = 'Rooms slept in cannot exceed the rooms occupied.';
        }

        return $errors;
    }

    /** @return array<int, array<string, int>> category id => figures */
    public function roomBreakdown(): array
    {
        return collect($this->validated('rooms') ?? [])
            ->filter(fn ($row) => collect($row)->filter(fn ($v) => $v !== null)->isNotEmpty())
            ->map(fn ($row) => collect(self::FIGURES)->mapWithKeys(fn ($f) => [$f => (int) ($row[$f] ?? 0)])->all())
            ->all();
    }
}
