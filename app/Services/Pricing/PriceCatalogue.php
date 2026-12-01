<?php

namespace App\Services\Pricing;

use App\Enums\OperationalModule;
use App\Models\OperationalCategory;
use Illuminate\Support\Collection;

/**
 * The pricing categories each operational module can be priced by. Fixed
 * categories are always present; category-based prices follow the
 * administrator-configured operational categories (participant, room and
 * hospitality service categories).
 */
class PriceCatalogue
{
    public const UNITS = [
        'per_person' => 'per person',
        'per_room_night' => 'per room-night',
        'per_beneficiary' => 'per beneficiary',
        'per_service' => 'per service',
        'per_participant_day' => 'per participant per day',
        'per_serving' => 'per serving',
        'per_day' => 'per day',
    ];

    /**
     * Fixed pricing categories per module: key => [label, unit, kind, required?],
     * where kind says whether the calculated amount is a cost to KSG or
     * revenue. Items are required unless the fourth element is false.
     * Conference and accommodation items follow the KSG consolidated charge
     * sheet (Pricing Structure of December 2025, Addendum No. 1).
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: string, 3?: bool}>>
     */
    private const FIXED = [
        'catering' => [
            'paid_staff' => ['Food cost – paid KSG staff', 'per_person', 'cost'],
            'unpaid_staff' => ['Food cost – unpaid KSG staff', 'per_person', 'cost'],
            'other_participants' => ['Food cost – external and other participants (default rate)', 'per_person', 'cost'],
            'breakfast_standard' => ['Meal charge – breakfast, standard', 'per_serving', 'revenue', false],
            'breakfast_executive' => ['Meal charge – breakfast, executive', 'per_serving', 'revenue', false],
            'tea_standard' => ['Meal charge – tea with snacks, standard', 'per_serving', 'revenue', false],
            'tea_executive' => ['Meal charge – tea with snacks, executive', 'per_serving', 'revenue', false],
            'lunch' => ['Meal charge – lunch with a soft drink', 'per_serving', 'revenue', false],
            'dinner' => ['Meal charge – dinner with a soft drink', 'per_serving', 'revenue', false],
        ],
        'housekeeping' => [
            'operational_cost' => ['Housekeeping operational cost per occupied room-night', 'per_room_night', 'cost'],
        ],
        'hospitality' => [
            'default_service' => ['Default hospitality service rate', 'per_beneficiary', 'cost'],
        ],
        'conference' => [
            'full_day_package' => ['Full-day conference package', 'per_participant_day', 'revenue'],
            'half_day_package' => ['Half-day conference package', 'per_participant_day', 'revenue'],
            'venue_under_30' => ['Hall hire – fewer than 30 participants', 'per_day', 'revenue'],
            'venue_30_50' => ['Hall hire – 30 to 50 participants', 'per_day', 'revenue'],
            'venue_51_100' => ['Hall hire – 51 to 100 participants', 'per_day', 'revenue'],
            'venue_101_150' => ['Hall hire – 101 to 150 participants', 'per_day', 'revenue'],
            'venue_151_200' => ['Hall hire – 151 to 200 participants', 'per_day', 'revenue'],
            'venue_over_200' => ['Hall hire – more than 200 participants (negotiated)', 'per_day', 'revenue', false],
            'accommodation' => ['Residential conference package – bed and breakfast', 'per_room_night', 'revenue'],
            'breakfast' => ['Breakfast – non-residential participants', 'per_serving', 'revenue'],
            'lunch' => ['Lunch with a soft drink – venue hire only', 'per_serving', 'revenue'],
            'dinner' => ['Dinner with a soft drink', 'per_serving', 'revenue'],
            'refreshments' => ['Snacks and tea / coffee – venue hire only', 'per_serving', 'revenue'],
            'conference_cost' => ['Conference direct cost', 'per_participant_day', 'cost', false],
        ],
    ];

    /**
     * Hall hire bands by total participants: pricing key => [minimum, maximum|null].
     *
     * @var array<string, array{0: int, 1: int|null}>
     */
    public const VENUE_BANDS = [
        'venue_under_30' => [1, 29],
        'venue_30_50' => [30, 50],
        'venue_51_100' => [51, 100],
        'venue_101_150' => [101, 150],
        'venue_151_200' => [151, 200],
        'venue_over_200' => [201, null],
    ];

    /** Category prices fall back to this fixed price when left blank. */
    private const CATEGORY_FALLBACK = [
        'catering' => 'other_participants',
        'hospitality' => 'default_service',
    ];

    /**
     * Board bases rooms are let on (charge sheet Tables 11 to 15).
     *
     * @var array<string, string>
     */
    public const BOARDS = [
        'bed_only' => 'Bed only',
        'bed_breakfast' => 'Bed and breakfast',
        'half_board' => 'Half board',
        'full_board' => 'Full board',
    ];

    /** Pricing-key suffix of a room category's staff room rate. */
    public const STAFF_RATE = 'staff';

    /**
     * Meals catering records servings of; each is charged at its meal charge
     * (charge sheet Table 9). Breakfast is the one meal served once a day.
     *
     * @var array<string, string>
     */
    public const MEALS = [
        'breakfast_standard' => 'Breakfast – standard',
        'breakfast_executive' => 'Breakfast – executive',
        'tea_standard' => 'Tea with snacks – standard',
        'tea_executive' => 'Tea with snacks – executive',
        'lunch' => 'Lunch',
        'dinner' => 'Dinner',
    ];

    /** Groups whose meals are charged; unpaid KSG staff eat free of charge. */
    public const CHARGED_MEAL_GROUPS = ['paid_staff', 'other_participants'];

    /**
     * Every pricing category of a module, fixed ones first.
     *
     * @return Collection<int, array{key: string, label: string, unit: string, kind: string, category_id: int|null, required: bool, unit_options: array<int, string>, fallback: string|null}>
     */
    public function items(OperationalModule $module): Collection
    {
        $fixed = collect(self::FIXED[$module->value])->map(fn (array $item, string $key) => [
            'key' => $key,
            'label' => $item[0],
            'unit' => $item[1],
            'kind' => $item[2],
            'category_id' => null,
            'required' => $item[3] ?? true,
            'unit_options' => [$item[1]],
            'fallback' => null,
        ])->values();

        return $fixed->concat($this->categoryItems($module));
    }

    /** @return Collection<int, array{key: string, label: string, unit: string, kind: string, category_id: int, required: bool, unit_options: array<int, string>, fallback: string}> */
    public function categoryItems(OperationalModule $module): Collection
    {
        if ($module === OperationalModule::Housekeeping) {
            return $this->roomItems();
        }

        $fallback = self::CATEGORY_FALLBACK[$module->value] ?? null;
        if (! $fallback) {
            return collect();
        }
        [, $unit, $kind] = self::FIXED[$module->value][$fallback];

        return OperationalCategory::for($module)->get()->map(fn (OperationalCategory $category) => [
            'key' => self::categoryKey($category->id),
            'label' => $category->name,
            'unit' => $unit,
            'kind' => $kind,
            'category_id' => $category->id,
            'required' => false,
            'unit_options' => $module === OperationalModule::Hospitality ? ['per_beneficiary', 'per_service'] : [$unit],
            'fallback' => $fallback,
        ]);
    }

    /**
     * Each room category is priced per board basis, plus one staff room rate.
     *
     * @return Collection<int, array{key: string, label: string, unit: string, kind: string, category_id: int, required: bool, unit_options: array<int, string>, fallback: null}>
     */
    private function roomItems(): Collection
    {
        $bases = self::BOARDS + [self::STAFF_RATE => 'Staff rate (any board basis)'];

        return OperationalCategory::for(OperationalModule::Housekeeping)->get()->flatMap(fn (OperationalCategory $category) => collect($bases)
            ->map(fn (string $label, string $basis) => [
                'key' => self::roomKey($category->id, $basis),
                'label' => $category->name.' – '.$label,
                'unit' => 'per_room_night',
                'kind' => 'revenue',
                'category_id' => $category->id,
                'required' => false,
                'unit_options' => ['per_room_night'],
                'fallback' => null,
            ])->values());
    }

    public function fallbackKey(OperationalModule $module): ?string
    {
        return self::CATEGORY_FALLBACK[$module->value] ?? null;
    }

    public function kind(OperationalModule $module, string $key): string
    {
        if (str_starts_with($key, 'room:')) {
            return 'revenue';
        }

        $fallback = self::CATEGORY_FALLBACK[$module->value] ?? null;

        return self::FIXED[$module->value][$key][2]
            ?? ($fallback ? self::FIXED[$module->value][$fallback][2] : 'cost');
    }

    /** What the module's amounts represent, for headings. */
    public function amountLabel(OperationalModule $module): string
    {
        return match ($module) {
            OperationalModule::Catering => 'Projected meal charges and food cost',
            OperationalModule::Housekeeping => 'Projected accommodation revenue and housekeeping cost',
            OperationalModule::Hospitality => 'Projected hospitality cost',
            OperationalModule::Conference => 'Projected conference revenue and costs',
        };
    }

    /**
     * How a price is applied to the figures staff enter, in plain words.
     * Mirrors the terms built by PricingCalculator.
     */
    public function rule(OperationalModule $module, string $key): string
    {
        if (str_starts_with($key, 'room:')) {
            return str_ends_with($key, ':'.self::STAFF_RATE)
                ? '× staff rooms in this room category. Blank = staff rooms cannot be submitted.'
                : '× participant rooms in this room category on this board basis. Blank = not offered.';
        }

        if (str_starts_with($key, 'category:')) {
            return match ($module) {
                OperationalModule::Catering => '× participants fed in this category. Blank uses the default food cost.',
                OperationalModule::Housekeeping => '',
                OperationalModule::Hospitality => '× beneficiaries (or once per service) for services in this category. Blank uses the default rate.',
                OperationalModule::Conference => '',
            };
        }

        if (isset(self::VENUE_BANDS[$key])) {
            [$min, $max] = self::VENUE_BANDS[$key];

            return '× conference days, venue hire with '.($max === null ? 'more than '.($min - 1) : $min.'–'.$max).' participants.';
        }

        return match ($module->value.'.'.$key) {
            'catering.paid_staff' => '× paid KSG staff fed.',
            'catering.unpaid_staff' => '× unpaid KSG staff fed.',
            'catering.other_participants' => '× other participants fed, when no participant categories are entered.',
            'catering.breakfast_standard', 'catering.breakfast_executive', 'catering.tea_standard', 'catering.tea_executive', 'catering.lunch', 'catering.dinner' => '× servings to paid KSG staff and other participants. Unpaid staff eat free. Blank = not charged.',
            'housekeeping.operational_cost' => '× rooms occupied.',
            'hospitality.default_service' => '× beneficiaries, for services without their own category price.',
            'conference.full_day_package' => '× participants × days, full-day package.',
            'conference.half_day_package' => '× participants × days, half-day package.',
            'conference.accommodation' => '× rooms × nights (days − 1), when accommodation is required.',
            'conference.breakfast' => '× servings, when catering is required and no accommodation is booked.',
            'conference.lunch' => '× servings, venue hire only (packages include lunch).',
            'conference.dinner' => '× servings, when catering is required.',
            'conference.refreshments' => '× servings, venue hire only (packages include tea breaks).',
            'conference.conference_cost' => '× participants × days. Blank = no direct cost recorded.',
            default => '',
        };
    }

    /** Pricing key of a room category's rate on a board basis, or its staff rate. */
    public static function roomKey(int $categoryId, string $basis): string
    {
        return 'room:'.$categoryId.':'.$basis;
    }

    public static function categoryKey(int $categoryId): string
    {
        return 'category:'.$categoryId;
    }

    public static function unitLabel(string $unit): string
    {
        return self::UNITS[$unit] ?? str_replace('_', ' ', $unit);
    }
}
