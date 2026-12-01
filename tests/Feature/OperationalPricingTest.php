<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\Hostel;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Models\PricingConfiguration;
use App\Models\PricingItem;
use App\Models\Setting;
use App\Services\Pricing\PriceCatalogue;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    /** @param  array<string, float|int>  $prices */
    private function activePrices(OperationalModule $module, string $campus, array $prices): PricingConfiguration
    {
        return PricingConfiguration::factory()->forModule($module)->active()->withPrices($prices)->create([
            'campus_id' => $this->campus($campus)->id,
            'effective_from' => today()->subMonth(),
        ]);
    }

    private function category(OperationalModule $module, string $name): OperationalCategory
    {
        return OperationalCategory::where('module', $module->value)->where('name', $name)->firstOrFail();
    }

    public function test_each_campus_catering_record_uses_its_own_campus_prices(): void
    {
        $this->activePrices(OperationalModule::Catering, 'LK', ['paid_staff' => 500, 'unpaid_staff' => 100, 'other_participants' => 700]);
        $this->activePrices(OperationalModule::Catering, 'MSA', ['paid_staff' => 650, 'unpaid_staff' => 100, 'other_participants' => 700]);

        foreach (['LK', 'MSA'] as $code) {
            $user = $this->staffMember('campus-housekeeper', $this->campus($code));
            $this->actingAs($user)->post(route('catering.store'), [
                'campus_id' => $this->campus($code)->id, 'reporting_date' => today()->toDateString(),
                'paid_staff' => 10, 'unpaid_staff' => 2, 'other_participants' => 3, 'intent' => 'submit',
            ])->assertRedirect();
        }

        $this->assertSame('7300.00', CateringDailyRecord::where('campus_id', $this->campus('LK')->id)->sole()->projected_cost);
        $this->assertSame('8800.00', CateringDailyRecord::where('campus_id', $this->campus('MSA')->id)->sole()->projected_cost);
    }

    public function test_catering_category_prices_apply_and_blank_categories_use_the_default_rate(): void
    {
        $programme = $this->category(OperationalModule::Catering, 'Programme participants');
        $guests = $this->category(OperationalModule::Catering, 'Visiting guests');
        $this->activePrices(OperationalModule::Catering, 'LK', [
            'paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 700, 'category:'.$programme->id => 900,
        ]);
        $user = $this->staffMember('campus-housekeeper', $this->campus());

        $this->actingAs($user)->post(route('catering.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'paid_staff' => 1, 'unpaid_staff' => 0, 'participants' => [$programme->id => 2, $guests->id => 3], 'intent' => 'submit',
        ])->assertRedirect();

        $record = CateringDailyRecord::sole();
        // 1 × 500 + 2 × 900 (category price) + 3 × 700 (default rate)
        $this->assertSame('4400.00', $record->projected_cost);
        $this->assertNull($record->projected_revenue);
        $this->assertSame(['paid_staff', 'category:'.$programme->id, 'category:'.$guests->id], array_column($record->pricing_snapshot['lines'], 'key'));
    }

    public function test_submitted_records_keep_their_unit_prices_when_campus_prices_change(): void
    {
        $prices = $this->activePrices(OperationalModule::Catering, 'LK', ['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 0]);
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $payload = ['campus_id' => $this->campus()->id, 'unpaid_staff' => 0, 'other_participants' => 0];

        $this->actingAs($user)->post(route('catering.store'), $payload + ['reporting_date' => today()->toDateString(), 'paid_staff' => 10, 'intent' => 'submit']);
        $this->actingAs($user)->post(route('catering.store'), $payload + ['reporting_date' => today()->subDay()->toDateString(), 'paid_staff' => 10, 'intent' => 'draft']);
        [$submitted, $draft] = [CateringDailyRecord::whereDate('reporting_date', today())->sole(), CateringDailyRecord::whereDate('reporting_date', today()->subDay())->sole()];
        $this->assertNotNull($submitted->prices_frozen_at);
        $this->assertNull($draft->prices_frozen_at);

        PricingItem::where('pricing_configuration_id', $prices->id)->where('pricing_key', 'paid_staff')->update(['unit_price' => 800]);

        $this->actingAs($user)->put(route('catering.update', $submitted), $payload + ['paid_staff' => 12, 'intent' => 'submit'])->assertRedirect();
        $this->actingAs($user)->put(route('catering.update', $draft), $payload + ['paid_staff' => 12, 'intent' => 'draft'])->assertRedirect();

        // The corrected quantity is priced at the unit price fixed on submission.
        $this->assertSame('6000.00', $submitted->refresh()->projected_cost);
        $this->assertSame('9600.00', $draft->refresh()->projected_cost);
    }

    public function test_records_without_active_campus_prices_have_no_projected_amounts(): void
    {
        $this->activePrices(OperationalModule::Catering, 'MSA', ['paid_staff' => 650, 'unpaid_staff' => 0, 'other_participants' => 0]);
        PricingConfiguration::factory()->pending()->withPrices(['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 0])
            ->create(['campus_id' => $this->campus()->id]);
        $user = $this->staffMember('campus-housekeeper', $this->campus());

        $this->actingAs($user)->post(route('catering.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'paid_staff' => 10, 'unpaid_staff' => 0, 'other_participants' => 0, 'intent' => 'submit',
        ])->assertRedirect();

        $record = CateringDailyRecord::sole();
        $this->assertNull($record->projected_cost);
        $this->assertNull($record->pricing_snapshot);
    }

    public function test_unpriced_records_cannot_be_submitted_when_prices_are_required_but_can_be_drafted(): void
    {
        Setting::put('pricing.require_for_submission', true);
        $this->activePrices(OperationalModule::Catering, 'LK', ['paid_staff' => 500, 'unpaid_staff' => 100, 'other_participants' => 700]);
        $payload = ['reporting_date' => today()->toDateString(), 'paid_staff' => 10, 'unpaid_staff' => 2, 'other_participants' => 3];

        $msa = $this->staffMember('campus-housekeeper', $this->campus('MSA'));
        $this->actingAs($msa)->post(route('catering.store'), $payload + ['campus_id' => $this->campus('MSA')->id, 'intent' => 'submit'])
            ->assertSessionHasErrors('pricing');
        $this->assertDatabaseCount('catering_daily_records', 0);

        $this->actingAs($msa)->post(route('catering.store'), $payload + ['campus_id' => $this->campus('MSA')->id, 'intent' => 'draft'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RecordStatus::Draft, CateringDailyRecord::sole()->status);

        $lk = $this->staffMember('campus-housekeeper', $this->campus('LK'));
        $this->actingAs($lk)->post(route('catering.store'), $payload + ['campus_id' => $this->campus('LK')->id, 'intent' => 'submit'])
            ->assertSessionHasNoErrors();
        $priced = CateringDailyRecord::where('campus_id', $this->campus('LK')->id)->sole();
        $this->assertSame(RecordStatus::Submitted, $priced->status);
        $this->assertSame('7300.00', $priced->projected_cost);
    }

    public function test_housekeeping_rates_are_fixed_at_submission_and_cost_uses_the_price_list(): void
    {
        $deluxe = $this->category(OperationalModule::Housekeeping, 'Deluxe rooms');
        $prices = $this->activePrices(OperationalModule::Housekeeping, 'LK', [
            'operational_cost' => 400, PriceCatalogue::roomKey($deluxe->id, 'half_board') => 4600, PriceCatalogue::roomKey($deluxe->id, 'staff') => 1200,
        ]);
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $hostel = Hostel::factory()->create(['campus_id' => $this->campus()->id]);
        $hostel->categories()->attach($deluxe->id);

        $this->actingAs($user)->post(route('housekeeping.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'intent' => 'submit',
            'total_rooms' => 30, 'rooms_out_of_service' => 0,
            'hostels' => [$hostel->id => ['lines' => [['package' => $deluxe->id.':half_board', 'participant_rooms' => 10, 'staff_rooms' => 2]]]],
        ])->assertRedirect();

        $record = HousekeepingDailyRecord::sole();
        $this->assertSame('48400.00', $record->projected_revenue); // 10 × 4,600 + 2 × 1,200 staff
        $this->assertSame('4800.00', $record->projected_cost);     // 12 occupied × 400

        // A later price change does not reprice the submitted report, even when it is edited.
        $prices->items()->where('pricing_key', PriceCatalogue::roomKey($deluxe->id, 'half_board'))->update(['unit_price' => 9000]);
        $this->actingAs($user)->put(route('housekeeping.update', $record), [
            'intent' => 'submit', 'total_rooms' => 30, 'rooms_out_of_service' => 0,
            'hostels' => [$hostel->id => ['lines' => [['package' => $deluxe->id.':half_board', 'participant_rooms' => 11, 'staff_rooms' => 2]]]],
        ])->assertRedirect();
        $this->assertSame('53000.00', $record->fresh()->projected_revenue); // 11 × 4,600 + 2 × 1,200
    }

    public function test_hospitality_prices_follow_the_service_category_and_its_unit(): void
    {
        $vip = $this->category(OperationalModule::Hospitality, 'VIP reception');
        $guestServices = $this->category(OperationalModule::Hospitality, 'Guest services');
        $prices = $this->activePrices(OperationalModule::Hospitality, 'LK', ['default_service' => 200, 'category:'.$vip->id => 15000]);
        $prices->items()->where('pricing_key', 'category:'.$vip->id)->update(['unit' => 'per_service']);
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $payload = ['campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'service_description' => 'Reception',
            'guests_served' => 5, 'ksg_staff_served' => 3, 'external_guests_served' => 2, 'intent' => 'submit'];

        $this->actingAs($user)->post(route('hospitality.store'), ['category_id' => $vip->id] + $payload)->assertRedirect();
        $this->actingAs($user)->post(route('hospitality.store'), ['category_id' => $guestServices->id] + $payload)->assertRedirect();

        $this->assertSame('15000.00', HospitalityRecord::where('category_id', $vip->id)->sole()->projected_cost);
        $this->assertSame('2000.00', HospitalityRecord::where('category_id', $guestServices->id)->sole()->projected_cost); // 10 × default 200
    }

    /** Charge-sheet conference rates. */
    private function conferencePrices(): PricingConfiguration
    {
        return $this->activePrices(OperationalModule::Conference, 'LK', [
            'full_day_package' => 3500, 'half_day_package' => 3000,
            'venue_under_30' => 15000, 'venue_30_50' => 20000, 'venue_51_100' => 50000, 'venue_101_150' => 75000, 'venue_151_200' => 100000,
            'accommodation' => 2320, 'breakfast' => 800, 'lunch' => 1300, 'dinner' => 1300, 'refreshments' => 928,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function registerConference(array $overrides): ConferenceRecord
    {
        $this->actingAs($this->staffMember('campus-housekeeper', $this->campus()))->post(route('conferences.store'), $overrides + [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'name' => 'Leadership workshop', 'organiser' => 'HR', 'venue' => 'Main hall',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
            'ksg_participants' => 0, 'external_participants' => 0, 'accommodation_required' => 0, 'catering_required' => 0,
            'conference_status' => 'planned', 'intent' => 'submit',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return ConferenceRecord::latest('id')->firstOrFail();
    }

    public function test_conference_packages_charge_participant_days_and_only_meals_they_do_not_include(): void
    {
        $this->conferencePrices();

        $fullDay = $this->registerConference([
            'name' => 'Leadership workshop', 'conference_package' => 'full_day', 'end_date' => today()->addDays(2)->toDateString(),
            'ksg_participants' => 10, 'external_participants' => 5, 'accommodation_required' => 1, 'rooms_required' => 4,
            'catering_required' => 1, 'breakfast_count' => 15, 'lunch_count' => 45, 'dinner_count' => 10, 'refreshments_count' => 30,
        ]);
        $halfDay = $this->registerConference(['name' => 'Briefing', 'conference_package' => 'half_day', 'ksg_participants' => 15]);

        // 15 × 3,500 × 3 days + 4 rooms × 2,320 × 2 nights + 10 dinners × 1,300. Lunch and tea are in the
        // package and breakfast in the residential bed-and-breakfast package.
        $this->assertSame('189060.00', $fullDay->projected_revenue);
        $this->assertSame(['full_day_package', 'accommodation', 'dinner'], array_column($fullDay->pricing_snapshot['lines'], 'key'));
        $this->assertSame('45000.00', $halfDay->projected_revenue); // 15 × 3,000 × 1 day
    }

    public function test_venue_hire_charges_the_band_for_the_group_size_and_every_meal(): void
    {
        $this->conferencePrices();

        $thirty = $this->registerConference([
            'conference_package' => 'venue_hire', 'end_date' => today()->addDay()->toDateString(),
            'ksg_participants' => 20, 'external_participants' => 10,
            'catering_required' => 1, 'breakfast_count' => 30, 'lunch_count' => 60, 'refreshments_count' => 60,
        ]);
        $large = $this->registerConference(['conference_package' => 'venue_hire', 'external_participants' => 250]);

        // 30 participants is the 30–50 band: 20,000 × 2 days + 30 × 800 + 60 × 1,300 + 60 × 928.
        $this->assertSame('197680.00', $thirty->projected_revenue);
        $this->assertSame(['venue_30_50', 'breakfast', 'lunch', 'refreshments'], array_column($thirty->pricing_snapshot['lines'], 'key'));
        // Hall hire above 200 participants is negotiated: no published rate, no amount.
        $this->assertSame('0.00', $large->projected_revenue);
    }

    public function test_catering_meal_charges_and_conference_direct_costs_give_revenue_and_cost(): void
    {
        $this->activePrices(OperationalModule::Catering, 'LK', [
            'paid_staff' => 400, 'unpaid_staff' => 400, 'other_participants' => 450,
            'breakfast_standard' => 800, 'breakfast_executive' => 1000, 'tea_standard' => 300, 'lunch' => 1300, 'dinner' => 1300,
        ]);
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $payload = [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'paid_staff' => 10, 'unpaid_staff' => 2, 'other_participants' => 3, 'intent' => 'submit',
            'meals' => [
                'breakfast_standard' => ['paid_staff' => 6, 'unpaid_staff' => 2],
                'breakfast_executive' => ['other_participants' => 3],
                'tea_standard' => ['paid_staff' => 20, 'other_participants' => 6],
                'tea_executive' => ['paid_staff' => 4],
                'lunch' => ['paid_staff' => 10, 'unpaid_staff' => 2, 'other_participants' => 3],
            ],
        ];

        // Breakfast, lunch and dinner are served at most once per person fed.
        $this->actingAs($user)->post(route('catering.store'), array_replace_recursive($payload, ['meals' => ['breakfast_executive' => ['paid_staff' => 5]]]))
            ->assertSessionHasErrors('meals.breakfast_standard.paid_staff');

        $this->actingAs($user)->post(route('catering.store'), $payload)->assertRedirect();

        $catering = CateringDailyRecord::sole();
        $this->assertSame('6150.00', $catering->projected_cost);     // 10 × 400 + 2 × 400 + 3 × 450
        // 6 × 800 + 3 × 1,000 + 26 × 300 + 13 × 1,300; executive tea has no price, unpaid staff are not charged.
        $this->assertSame('32500.00', $catering->projected_revenue);
        $this->assertSame(5, $catering->mealCounts()->count());

        $prices = $this->conferencePrices();
        $prices->items()->create(['pricing_key' => 'conference_cost', 'label' => 'Conference direct cost', 'unit' => 'per_participant_day', 'unit_price' => 1200]);
        $conference = $this->registerConference(['conference_package' => 'full_day', 'ksg_participants' => 10, 'end_date' => today()->addDay()->toDateString()]);

        $this->assertSame('70000.00', $conference->projected_revenue); // 10 × 3,500 × 2 days
        $this->assertSame('24000.00', $conference->projected_cost);    // 10 × 1,200 × 2 days
    }

    public function test_entry_form_shows_campus_prices_read_only_without_price_inputs(): void
    {
        $this->activePrices(OperationalModule::Catering, 'LK', ['paid_staff' => 512.5, 'unpaid_staff' => 0, 'other_participants' => 700]);
        $user = $this->staffMember('support-staff', $this->campus(), ['catering.enter']);

        $this->actingAs($user)->get(route('catering.create'))->assertOk()
            ->assertSee('Applicable Prices')
            ->assertSee('512.50')
            ->assertDontSee('name="prices', false);

        $this->actingAs($this->staffMember('support-staff', $this->campus('MSA'), ['catering.enter']))->get(route('catering.create'))->assertOk()
            ->assertSee('No active prices apply to');
    }
}
