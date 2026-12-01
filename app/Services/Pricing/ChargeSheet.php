<?php

namespace App\Services\Pricing;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\OperationalCategory;
use Illuminate\Support\Collection;

/**
 * Tariffs of the KSG consolidated charge sheet (Pricing Structure of
 * December 2025 as amended by Addendum No. 1) that the operational modules
 * calculate with, expressed as pricing keys per campus. Room rates are the
 * bed-only rates: meals are priced by catering and conferences. Category
 * prices are given by category name and resolved to the configured
 * operational categories when imported.
 */
class ChargeSheet
{
    public const REFERENCE = 'KSG/PS/2025/CS.1';

    /** Campus codes the charge sheet prices (ELITI is not a campus in this system). */
    public const CAMPUSES = ['LK', 'MSA', 'EMB', 'BAR', 'MTG'];

    /**
     * Room rates per room per night by board basis (Tables 11 to 15):
     * [bed only, bed and breakfast, half board, full board]. Rates are for
     * single occupancy. Staff room rates are not on the charge sheet.
     *
     * @var array<string, array<string, array{0: int, 1: int, 2: int, 3: int}>>
     */
    private const ROOMS = [
        'LK' => [
            'Standard rooms' => [2000, 2800, 4600, 5800],
            'Deluxe rooms' => [2000, 2800, 4600, 5800],
            'Executive rooms' => [3000, 3800, 4800, 6000],
        ],
        'MSA' => [
            'Standard rooms' => [1500, 2300, 3500, 4700],
            'Deluxe rooms' => [2000, 2800, 4000, 5200],
            'Ultra-Modern superior rooms' => [2500, 3300, 4500, 5700],
            'Ultra-Modern elegant rooms' => [3000, 3800, 5000, 6200],
            'Ultra-Modern executive rooms' => [3500, 4300, 5500, 6700],
            'Ultra-Modern suites' => [4700, 5500, 6700, 8000],
        ],
        'MTG' => [
            'Standard rooms' => [1500, 2200, 3000, 4000],
            'Deluxe rooms' => [2000, 2500, 3500, 4200],
            'Executive rooms' => [2500, 3000, 4000, 4500],
        ],
        'EMB' => [
            'Standard rooms' => [1500, 2500, 3700, 4200],
            'Deluxe rooms' => [2000, 2800, 4200, 4800],
        ],
        'BAR' => [
            'Standard rooms' => [1000, 1800, 3000, 4400],
            'Deluxe rooms' => [1500, 2300, 3500, 4800],
            'Guest house rooms' => [2500, 3300, 4500, 5500],
            'Cottages' => [3000, 3800, 5000, 5800],
        ],
    ];

    /**
     * Hostels and blocks named in the notes to Tables 11 to 15, with the
     * room categories they hold: campus code => hostel => categories.
     *
     * @var array<string, array<string, array<int, string>>>
     */
    public const HOSTELS = [
        'LK' => [
            'Wamalwa Hostel' => ['Deluxe rooms'], 'Sawe Hostel' => ['Deluxe rooms'], 'Mekatilili Hostel' => ['Deluxe rooms'],
            'Gateere Hostel' => ['Deluxe rooms'], 'Margaret Kobia Hostel' => ['Executive rooms'],
        ],
        'MSA' => [
            'Galana Block' => ['Standard rooms'], 'Sabaki Block' => ['Standard rooms'], 'Mzima Block' => ['Standard rooms'],
            'Marere Block' => ['Standard rooms'], 'Bahari Block' => ['Deluxe rooms'],
            'Ultra-Modern Complex' => ['Ultra-Modern superior rooms', 'Ultra-Modern elegant rooms', 'Ultra-Modern executive rooms', 'Ultra-Modern suites'],
        ],
        'MTG' => ['Mwalughanje Hostel' => ['Standard rooms'], 'Wasini Block' => ['Deluxe rooms'], 'Chale Block' => ['Deluxe rooms'], 'Guest House' => ['Executive rooms']],
        'EMB' => ['Kiambere Hostel' => ['Standard rooms'], 'Jumuiya Hostel' => ['Deluxe rooms']],
        'BAR' => [
            'Soi Hostel' => ['Standard rooms'], 'Tamkutung Hostel' => ['Standard rooms'], 'Koilegen Block' => ['Deluxe rooms'],
            'Victoria Guest House' => ['Guest house rooms'], 'Cottages' => ['Cottages'],
        ],
    ];

    /**
     * Conference packages, hall hire, residential conference package and
     * meals (Tables 9, 20 to 23); the same at every campus. Hall hire for
     * more than 200 participants is negotiated and left unpriced.
     *
     * @var array<string, int>
     */
    private const CONFERENCE = [
        'full_day_package' => 3500,
        'half_day_package' => 3000,
        'venue_under_30' => 15000,
        'venue_30_50' => 20000,
        'venue_51_100' => 50000,
        'venue_101_150' => 75000,
        'venue_151_200' => 100000,
        'accommodation' => 2320,
        'breakfast' => 800,
        'lunch' => 1300,
        'dinner' => 1300,
        'refreshments' => 928,
    ];

    /**
     * Meals are charged per serving at the standalone meal rates (Table 9)
     * and hospitality is costed at the tea-with-snacks rates. Food and
     * conference direct costs are not on the charge sheet; campuses enter them.
     *
     * @var array<string, array<string, int>>
     */
    private const SERVICES = [
        'catering' => ['breakfast_standard' => 800, 'breakfast_executive' => 1000, 'tea_standard' => 300, 'tea_executive' => 500, 'lunch' => 1300, 'dinner' => 1300],
        'hospitality' => ['default_service' => 300, 'VIP reception' => 500, 'Refreshment service' => 300],
    ];

    /** @var array<string, string> */
    private const NOTES = [
        'catering' => 'Meals are charged per serving at the standalone meal rates (Table 9). Enter the food cost per person before submitting.',
        'housekeeping' => 'Room rates per room per night by board basis, single occupancy (Tables 11–15). Enter the staff room rates and the housekeeping operational cost before submitting.',
        'hospitality' => 'Tea with snacks: standard rate for general services, executive rate for VIP reception (Table 9).',
        'conference' => 'Conference packages, hall hire, residential conference package (bed and breakfast, standard room) and meals (Tables 9, 20–23). Hall hire for more than 200 participants is negotiated. Enter the conference direct cost per participant per day.',
    ];

    /**
     * Unit prices for a campus and module in the shape PricingWorkflow::save()
     * takes, with any category names that are not configured.
     *
     * @return array{prices: array<string, array{unit_price: float}>, missing: array<int, string>}
     */
    public function prices(Campus $campus, OperationalModule $module): array
    {
        if ($module === OperationalModule::Housekeeping) {
            return $this->roomPrices($campus->code);
        }

        $rates = $module === OperationalModule::Conference ? self::CONFERENCE : self::SERVICES[$module->value];
        $categories = OperationalCategory::for($module)->pluck('id', 'name');
        $fixed = app(PriceCatalogue::class)->items($module)->whereNull('category_id')->pluck('key');
        $prices = [];
        $missing = [];

        foreach ($rates as $key => $rate) {
            if ($fixed->contains($key)) {
                $prices[$key] = ['unit_price' => (float) $rate];
            } elseif ($categories->has($key)) {
                $prices[PriceCatalogue::categoryKey($categories[$key])] = ['unit_price' => (float) $rate];
            } else {
                $missing[] = $key;
            }
        }

        return ['prices' => $prices, 'missing' => $missing];
    }

    /** Whether the charge sheet has rates for a campus. */
    public function covers(?Campus $campus): bool
    {
        return $campus !== null && in_array($campus->code, self::CAMPUSES, true);
    }

    public function notes(OperationalModule $module): string
    {
        return 'From the consolidated charge sheet '.self::REFERENCE.'. '.self::NOTES[$module->value];
    }

    /** @return Collection<int, Campus> */
    public function campuses(): Collection
    {
        return Campus::active()->whereIn('code', self::CAMPUSES)->orderBy('name')->get();
    }

    /**
     * Room category and board basis rates of a campus, keyed like the price list.
     *
     * @return array{prices: array<string, array{unit_price: float}>, missing: array<int, string>}
     */
    private function roomPrices(string $campusCode): array
    {
        $categories = OperationalCategory::for(OperationalModule::Housekeeping)->pluck('id', 'name');
        $prices = [];
        $missing = [];

        foreach (self::ROOMS[$campusCode] ?? [] as $name => $rates) {
            if (! $categories->has($name)) {
                $missing[] = $name;

                continue;
            }
            foreach (array_keys(PriceCatalogue::BOARDS) as $index => $board) {
                $prices[PriceCatalogue::roomKey($categories[$name], $board)] = ['unit_price' => (float) $rates[$index]];
            }
        }

        return ['prices' => $prices, 'missing' => $missing];
    }
}
