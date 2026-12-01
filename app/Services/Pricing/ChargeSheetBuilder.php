<?php

namespace App\Services\Pricing;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\PricingConfiguration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The consolidated charge sheet: every campus's prices in effect on a date,
 * one table per operational module, with the price lists they come from as
 * the amendment record. The HTML page and the PDF both render this structure.
 */
class ChargeSheetBuilder
{
    /** Section order and headings follow the published charge sheet. */
    private const SECTIONS = [
        'housekeeping' => ['Accommodation', 'Room rates per room per night by board basis, and staff room rates. Occupancy is single unless stated otherwise.'],
        'conference' => ['Conferencing', 'Packages are per participant per day and include the conference room, projector, screen and PA system, stationery, water, tea breaks and lunch. Hall hire is per day by group size.'],
        'catering' => ['Catering', 'Food cost per person fed, and meal charges per serving to paid KSG staff and other participants.'],
        'hospitality' => ['Hospitality', 'Rates used to cost hospitality services.'],
    ];

    public function __construct(
        private PricingOverview $overview,
        private PriceCatalogue $catalogue,
    ) {}

    /**
     * @param  Collection<int, Campus>  $campuses
     * @return array{date: Carbon, campuses: Collection<int, Campus>, sections: array<int, array<string, mixed>>, amendments: Collection<int, PricingConfiguration>, generated_at: Carbon}
     */
    public function build(Collection $campuses, Carbon $date): array
    {
        $priced = PricingConfiguration::query()->whereIn('campus_id', $campuses->pluck('id'))->effectiveOn($date)->distinct()->pluck('campus_id');
        // Only campuses with prices in effect get a column.
        $campuses = $campuses->whereIn('id', $priced)->sortBy('name')->values();

        $sections = collect(self::SECTIONS)->map(function (array $heading, string $key) use ($campuses, $date) {
            $module = OperationalModule::from($key);
            $rows = $this->overview->comparison($module, $campuses, $date, withFallback: false)
                ->filter(fn (array $row) => collect($row['prices'])->contains(fn ($p) => $p !== null))
                ->map(fn (array $row) => $row + ['kind' => $this->catalogue->kind($module, $row['key'])])
                ->values();

            return ['module' => $module, 'title' => $heading[0], 'description' => $heading[1], 'rows' => $rows];
        })->values();

        $amendments = PricingConfiguration::query()
            ->whereIn('campus_id', $campuses->pluck('id'))
            ->effectiveOn($date)
            ->with(['campus:id,name', 'approver:id,name', 'activator:id,name'])
            ->orderBy('activated_at')->orderBy('id')
            ->get();

        return [
            'date' => $date,
            'campuses' => $campuses,
            'sections' => $sections->all(),
            'amendments' => $amendments,
            'generated_at' => now(),
        ];
    }
}
