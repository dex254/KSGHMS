<?php

namespace Database\Seeders;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\Hostel;
use App\Models\OperationalCategory;
use App\Services\Pricing\ChargeSheet;
use Illuminate\Database\Seeder;

/**
 * The hostels and blocks named in the consolidated charge sheet, with the
 * room categories they hold. Existing hostels keep their names and
 * categories, so administrators' changes survive a re-run.
 */
class HostelSeeder extends Seeder
{
    public function run(): void
    {
        $categories = collect(ChargeSheet::HOSTELS)->flatten()->unique()->values()
            ->mapWithKeys(fn (string $name, int $order) => [$name => OperationalCategory::firstOrCreate(
                ['module' => OperationalModule::Housekeeping->value, 'name' => $name], ['sort_order' => $order, 'is_active' => true],
            )->id]);

        foreach (ChargeSheet::HOSTELS as $code => $hostels) {
            $campus = Campus::firstWhere('code', $code);
            if (! $campus) {
                continue;
            }

            foreach ($hostels as $name => $categoryNames) {
                $hostel = Hostel::firstOrCreate(['campus_id' => $campus->id, 'name' => $name]);
                if ($hostel->wasRecentlyCreated) {
                    $hostel->categories()->attach($categories->only($categoryNames)->values()->all());
                }
            }
        }
    }
}
