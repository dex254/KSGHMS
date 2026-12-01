<?php

namespace App\Http\Requests\Records;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\Hostel;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Services\Pricing\PriceCatalogue;
use App\Services\Pricing\PricingCalculator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Housekeeping figures are entered per hostel: each package line is a room
 * category and board basis ("package", e.g. "12:half_board") with the rooms
 * occupied by participants and by staff. Rates come from the campus price
 * list; the record's participant, staff and occupied room totals are the
 * sums over the lines.
 *
 * Hostels are keyed by id, or by "new_<n>" with a name and room category
 * for a hostel being reported for the first time.
 */
class HousekeepingRecordRequest extends OperationalRecordRequest
{
    /** A line counts once rooms are entered; a room type chosen on its own is ignored. */
    private const LINE_FIELDS = ['participant_rooms', 'staff_rooms'];

    public static function module(): OperationalModule
    {
        return OperationalModule::Housekeeping;
    }

    public static function fieldRules(bool $submit): array
    {
        $count = ['nullable', 'integer', 'min:0', 'max:100000'];

        return [
            'total_rooms' => [$submit ? 'required' : 'nullable', 'integer', 'min:0', 'max:100000'],
            'rooms_out_of_service' => [$submit ? 'required' : 'nullable', 'integer', 'min:0', 'max:100000'],
            'participant_rooms' => $count,
            'staff_rooms' => $count,
            'rooms_occupied' => $count,
            'hostels' => ['nullable', 'array'],
            'hostels.*' => ['array'],
            'hostels.*.name' => ['nullable', 'string', 'max:120'],
            'hostels.*.category_id' => ['nullable', 'integer', Rule::exists('operational_categories', 'id')->where('module', OperationalModule::Housekeeping->value)],
            'hostels.*.lines' => ['nullable', 'array'],
            'hostels.*.lines.*.package' => ['nullable', 'string', 'regex:/^\d+:('.implode('|', array_keys(PriceCatalogue::BOARDS)).')$/'],
            'hostels.*.lines.*.participant_rooms' => $count,
            'hostels.*.lines.*.staff_rooms' => $count,
            'maintenance_issues' => ['nullable', 'string', 'max:5000'],
            'incidents' => ['nullable', 'string', 'max:5000'],
            'operational_notes' => ['nullable', 'string', 'max:5000'],
            'comments' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['hostels.*.lines.*.package.regex' => 'Choose the room type and board basis.'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Room totals are always the sums over the hostel lines.
        $lines = collect($this->input('hostels', []))
            ->filter(fn ($hostel) => is_array($hostel) && is_array($hostel['lines'] ?? null))
            ->flatMap(fn (array $hostel) => array_filter($hostel['lines'], 'is_array'));
        $sum = fn (string $field) => (int) $lines->sum(fn (array $line) => is_numeric($line[$field] ?? null) ? max(0, (int) $line[$field]) : 0);

        $participants = $sum('participant_rooms');
        $staff = $sum('staff_rooms');
        $this->merge(['participant_rooms' => $participants, 'staff_rooms' => $staff, 'rooms_occupied' => $participants + $staff]);
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator) {
            if ($validator->errors()->hasAny(['campus_id', 'reporting_date'])) {
                return;
            }
            $campusId = $this->campusId();
            $hostels = Hostel::where('campus_id', $campusId)->with('categories:id')->get()->keyBy('id');
            $categoryNames = OperationalCategory::for(OperationalModule::Housekeeping, false)->pluck('name', 'id');
            $rates = $this->submitting() ? $this->roomRates() : [];
            $campus = Campus::find($campusId)?->name ?? 'this campus';

            foreach ((array) $this->input('hostels', []) as $key => $hostel) {
                $lines = $this->linesOf($hostel);
                if (str_starts_with((string) $key, 'new_')) {
                    if ($lines !== [] && blank($hostel['name'] ?? null)) {
                        $validator->errors()->add("hostels.{$key}.name", 'Enter the hostel name.');
                    }
                    if ($lines !== [] && blank($hostel['category_id'] ?? null)) {
                        $validator->errors()->add("hostels.{$key}.category_id", 'Choose the room category of this hostel.');
                    }
                    $allowed = array_filter([(int) ($hostel['category_id'] ?? 0)]);
                } elseif (! $hostels->has((int) $key)) {
                    $validator->errors()->add("hostels.{$key}", 'This hostel does not belong to the selected campus.');

                    continue;
                } else {
                    $allowed = $hostels[(int) $key]->categories->pluck('id')->all();
                }

                foreach ($lines as $index => $line) {
                    $at = "hostels.{$key}.lines.{$index}";
                    [$categoryId, $board] = self::parsePackage($line['package'] ?? null);
                    if ($categoryId === null) {
                        $validator->errors()->add("{$at}.package", 'Choose the room type and board basis.');

                        continue;
                    }
                    if (! in_array($categoryId, $allowed, true)) {
                        $validator->errors()->add("{$at}.package", 'Choose one of the room types of this hostel.');

                        continue;
                    }
                    if (! $this->submitting()) {
                        continue;
                    }
                    $category = $categoryNames[$categoryId] ?? 'this room type';
                    if ((int) ($line['participant_rooms'] ?? 0) > 0 && ! isset($rates[$categoryId][$board])) {
                        $validator->errors()->add("{$at}.package", "{$campus} has no approved rate for {$category} – ".PriceCatalogue::BOARDS[$board].'. Ask the pricing officer to add it.');
                    }
                    if ((int) ($line['staff_rooms'] ?? 0) > 0 && ! isset($rates[$categoryId][PriceCatalogue::STAFF_RATE])) {
                        $validator->errors()->add("{$at}.staff_rooms", "{$campus} has no approved staff rate for {$category}. Ask the pricing officer to add it.");
                    }
                }
            }
        }];
    }

    public static function consistencyErrors(array $data): array
    {
        $total = self::int($data, 'total_rooms');
        $outOfService = self::int($data, 'rooms_out_of_service');
        $occupied = self::int($data, 'participant_rooms') + self::int($data, 'staff_rooms');
        $available = max(0, $total - $outOfService);
        $errors = [];

        if ($outOfService > $total) {
            $errors['rooms_out_of_service'] = 'Rooms out of service cannot exceed the total rooms.';
        }
        if ($occupied > $available) {
            $errors['rooms_occupied'] = 'Rooms occupied by participants and staff ('.$occupied.') cannot exceed the available rooms ('.$available.').';
        }

        return $errors;
    }

    /**
     * Hostels with at least one filled-in line, keyed as submitted.
     *
     * @return array<int|string, array{name: string|null, category_id: int|null, lines: array<int, array{category_id: int, board_basis: string, participant_rooms: int, staff_rooms: int}>}>
     */
    public function hostelBreakdown(): array
    {
        return collect($this->validated('hostels') ?? [])
            ->map(fn (array $hostel) => [
                'name' => isset($hostel['name']) ? trim(preg_replace('/\s+/', ' ', $hostel['name'])) : null,
                'category_id' => isset($hostel['category_id']) ? (int) $hostel['category_id'] : null,
                'lines' => array_values(array_map(function (array $line) {
                    [$categoryId, $board] = self::parsePackage($line['package']);

                    return [
                        'category_id' => $categoryId,
                        'board_basis' => $board,
                        'participant_rooms' => (int) ($line['participant_rooms'] ?? 0),
                        'staff_rooms' => (int) ($line['staff_rooms'] ?? 0),
                    ];
                }, $this->linesOf($hostel))),
            ])
            ->filter(fn (array $hostel) => $hostel['lines'] !== [])
            ->all();
    }

    public function campusId(): int
    {
        return $this->isCreating()
            ? (int) $this->input('campus_id')
            : (int) HousekeepingDailyRecord::whereKey($this->route('record'))->value('campus_id');
    }

    /** @return array{0: int|null, 1: string|null} room category id and board basis */
    public static function parsePackage(?string $package): array
    {
        if (! is_string($package) || ! preg_match('/^(\d+):(\w+)$/', $package, $match) || ! isset(PriceCatalogue::BOARDS[$match[2]])) {
            return [null, null];
        }

        return [(int) $match[1], $match[2]];
    }

    /**
     * Room rates that will price the record: the campus price list for its
     * date, or the rates fixed when it was submitted.
     *
     * @return array<int, array<string, float>>
     */
    private function roomRates(): array
    {
        $record = $this->isCreating()
            ? new HousekeepingDailyRecord(['campus_id' => $this->campusId(), 'reporting_date' => $this->input('reporting_date')])
            : HousekeepingDailyRecord::findOrFail($this->route('record'));

        return app(PricingCalculator::class)->sheetFor($record)['rates'] ?? [];
    }

    /**
     * Lines of a submitted hostel with at least one figure entered.
     *
     * @return array<int|string, array<string, mixed>>
     */
    private function linesOf(mixed $hostel): array
    {
        return array_filter((array) ($hostel['lines'] ?? []), fn ($line) => is_array($line)
            && collect($line)->only(self::LINE_FIELDS)->contains(fn ($v) => is_numeric($v) && (int) $v > 0));
    }
}
