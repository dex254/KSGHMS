<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use App\Models\CateringDailyRecord;
use App\Models\OperationalCategory;
use App\Models\PricingConfiguration;
use App\Services\Pricing\PriceCatalogue;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChargeSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function roomKey(string $category, string $board): string
    {
        return PriceCatalogue::roomKey(OperationalCategory::where('module', OperationalModule::Housekeeping->value)->where('name', $category)->value('id'), $board);
    }

    public function test_import_creates_draft_campus_price_lists_from_the_charge_sheet(): void
    {
        $officer = $this->staffMember('head-of-housekeeping');

        $this->artisan('ksg:import-charge-sheet', ['--by' => $officer->email, '--from' => today()->addDay()->toDateString()])->assertSuccessful();

        // Five charge-sheet campuses × four modules, all awaiting review.
        $this->assertSame(20, PricingConfiguration::where('status', PricingStatus::Draft->value)->where('configured_by', $officer->id)->count());
        $this->assertSame(0, PricingConfiguration::where('campus_id', $this->campus('HQ')->id)->count());

        $baringo = PricingConfiguration::where('campus_id', $this->campus('BAR')->id)->where('module', 'housekeeping')->sole();
        $this->assertSame(today()->addDay()->toDateString(), $baringo->effective_from->toDateString());
        // Every room category Baringo has, on all four board bases (Table 15).
        $rates = $baringo->rates();
        $this->assertCount(16, $rates);
        $this->assertSame([1000.0, 1800.0, 3000.0, 4400.0], [
            $rates[$this->roomKey('Standard rooms', 'bed_only')], $rates[$this->roomKey('Standard rooms', 'bed_breakfast')],
            $rates[$this->roomKey('Standard rooms', 'half_board')], $rates[$this->roomKey('Standard rooms', 'full_board')],
        ]);
        $this->assertSame(5800.0, $rates[$this->roomKey('Cottages', 'full_board')]);

        $catering = PricingConfiguration::where('campus_id', $this->campus('MSA')->id)->where('module', 'catering')->sole()->rates();
        $this->assertSame([800.0, 1000.0, 300.0, 500.0, 1300.0, 1300.0], [$catering['breakfast_standard'], $catering['breakfast_executive'],
            $catering['tea_standard'], $catering['tea_executive'], $catering['lunch'], $catering['dinner']]);

        $conference = PricingConfiguration::where('campus_id', $this->campus('MSA')->id)->where('module', 'conference')->sole()->rates();
        $this->assertSame([3500.0, 20000.0, 928.0], [$conference['full_day_package'], $conference['venue_30_50'], $conference['refreshments']]);
        $this->assertArrayNotHasKey('venue_over_200', $conference);
    }

    public function test_import_skips_campuses_with_open_price_lists_and_refuses_past_dates(): void
    {
        $officer = $this->staffMember('head-of-housekeeping');
        $pending = PricingConfiguration::factory()->pending()->forModule(OperationalModule::Catering)->create(['campus_id' => $this->campus()->id]);

        $this->artisan('ksg:import-charge-sheet', ['--by' => $officer->email, '--from' => today()->subDay()->toDateString()])->assertFailed();
        $this->assertSame(1, PricingConfiguration::count());

        $this->artisan('ksg:import-charge-sheet', ['--by' => $officer->email, '--campus' => ['LK'], '--module' => ['catering', 'conference']])
            ->expectsOutputToContain('Skipped: '.$pending->reference)
            ->assertSuccessful();
        $this->assertSame(1, PricingConfiguration::where('campus_id', $this->campus()->id)->where('module', 'catering')->count());
        $this->assertSame(1, PricingConfiguration::where('campus_id', $this->campus()->id)->where('module', 'conference')->count());
    }

    public function test_charge_sheet_shows_prices_in_effect_for_the_officers_campuses_and_downloads_as_pdf(): void
    {
        $standard = $this->roomKey('Standard rooms', 'bed_only');
        $executive = $this->roomKey('Executive rooms', 'half_board');
        $lk = PricingConfiguration::factory()->forModule(OperationalModule::Housekeeping)->active()
            ->withPrices(['operational_cost' => 350, $standard => 2000, $executive => 4800])
            ->create(['campus_id' => $this->campus()->id, 'effective_from' => today()->subMonth()]);
        PricingConfiguration::factory()->forModule(OperationalModule::Housekeeping)->active()
            ->withPrices(['operational_cost' => 300, $standard => 1555])
            ->create(['campus_id' => $this->campus('EMB')->id, 'effective_from' => today()->subMonth()]);
        PricingConfiguration::factory()->forModule(OperationalModule::Housekeeping)->pending()
            ->withPrices([$standard => 9999, 'operational_cost' => 0])
            ->create(['campus_id' => $this->campus('MSA')->id]);

        $this->actingAs($this->staffMember('head-of-housekeeping'))->get(route('pricing.charge-sheet'))->assertOk()
            ->assertSee('KSG/PS/2025/CS.1')
            ->assertSeeInOrder(['Accommodation', 'Embu Campus', 'Lower Kabete Campus', 'Executive rooms – Half board', '—', '4,800'])
            ->assertSee('1,555')
            ->assertDontSee('9,999')
            ->assertDontSee('Mombasa Campus')
            ->assertSee($lk->reference)
            ->assertSee('Conditions of charge');

        $officer = $this->staffMember('campus-housekeeper', $this->campus(), ['pricing.view']);
        $this->actingAs($officer)->get(route('pricing.charge-sheet'))->assertOk()
            ->assertSee('Lower Kabete Campus')->assertDontSee('Embu Campus');

        $pdf = $this->actingAs($officer)->get(route('pricing.charge-sheet', ['format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'charge_sheet_downloaded', 'user_id' => $officer->id]);
    }

    private function activeCatering(string $campus, array $prices): PricingConfiguration
    {
        return PricingConfiguration::factory()->forModule(OperationalModule::Catering)->active()->withPrices($prices)
            ->create(['campus_id' => $this->campus($campus)->id, 'effective_from' => today()->subMonth()]);
    }

    public function test_rates_page_compares_campus_prices_with_the_charge_sheet(): void
    {
        $manager = $this->staffMember('head-of-housekeeping');
        $current = $this->activeCatering('LK', ['paid_staff' => 400, 'unpaid_staff' => 400, 'other_participants' => 450, 'lunch' => 1000]);

        $this->actingAs($manager)->get(route('pricing.rates', ['campus_id' => $this->campus()->id]))->assertOk()
            ->assertSee($current->reference)
            ->assertSeeInOrder(['Meal charge – lunch with a soft drink', '× servings to paid KSG staff and other participants.', '1,300.00', '1,000.00', '-300.00'])
            ->assertSeeInOrder(['Meal charge – dinner with a soft drink', '1,300.00', 'Not set'])
            ->assertSee(e(route('pricing.create', ['campus_id' => $this->campus()->id, 'module' => 'catering', 'source' => 'charge-sheet'])), false);

        $this->actingAs($manager)->get(route('pricing.rates', ['campus_id' => $this->campus('HQ')->id]))->assertOk()
            ->assertSee('The charge sheet has no rates for Headquarters')
            ->assertDontSee('Apply charge sheet rates');

        // A campus-limited officer only ever sees their own campus.
        $officer = $this->staffMember('campus-housekeeper', $this->campus('EMB'), ['pricing.view']);
        $this->actingAs($officer)->get(route('pricing.rates', ['campus_id' => $this->campus()->id]))->assertOk()
            ->assertDontSee($current->reference)->assertDontSee('Apply charge sheet rates');
    }

    public function test_new_prices_can_start_from_the_charge_sheet_keeping_prices_it_does_not_set(): void
    {
        $this->activeCatering('LK', ['paid_staff' => 400, 'unpaid_staff' => 400, 'other_participants' => 450, 'lunch' => 1000]);

        $this->actingAs($this->staffMember('head-of-housekeeping'))
            ->get(route('pricing.create', ['campus_id' => $this->campus()->id, 'module' => 'catering', 'source' => 'charge-sheet']))->assertOk()
            ->assertSee('Pre-filled with the charge sheet rates')
            ->assertSee('name="prices[lunch][unit_price]"
                                           value="1300.00"', false)
            ->assertSee('name="prices[paid_staff][unit_price]"
                                           value="400.00"', false);
    }

    public function test_pricing_breakdown_adds_up_what_each_price_earned_and_cost(): void
    {
        $manager = $this->staffMember('head-of-housekeeping');
        $lk = $this->activeCatering('LK', ['paid_staff' => 400, 'unpaid_staff' => 300, 'other_participants' => 450, 'lunch' => 1300]);
        $this->activeCatering('MSA', ['paid_staff' => 500, 'unpaid_staff' => 300, 'other_participants' => 450, 'lunch' => 1200]);
        foreach ([['LK', 0, 10], ['LK', 1, 5], ['MSA', 0, 4]] as [$code, $daysAgo, $paid]) {
            $this->actingAs($this->staffMember('campus-housekeeper', $this->campus($code)))->post(route('catering.store'), [
                'campus_id' => $this->campus($code)->id, 'reporting_date' => today()->subDays($daysAgo)->toDateString(),
                'paid_staff' => $paid, 'unpaid_staff' => 0, 'other_participants' => 0, 'meals' => ['lunch' => ['paid_staff' => $paid]], 'intent' => 'submit',
            ])->assertRedirect();
        }
        $this->assertSame(3, CateringDailyRecord::count());

        // 15 × 1,300 at LK + 4 × 1,200 at MSA = 24,300 of meal charges.
        $this->actingAs($manager)->get(route('pricing.index', ['module' => 'catering', 'period' => 'custom', 'from' => today()->subDays(5)->toDateString(), 'to' => today()->toDateString()]))->assertOk()
            ->assertSee('Pricing breakdown – Catering')
            ->assertSeeInOrder(['Meal charge – lunch with a soft drink', '3', '19', '1,200.00 – 1,300.00', '19,500.00', '4,800.00', '24,300.00'])
            ->assertSeeInOrder(['Total revenue', '24,300.00', 'Total cost', '8,000.00']);

        $this->actingAs($manager)->get($lk->url())->assertOk()
            ->assertSeeInOrder(['Pricing breakdown', 'Meal charge – lunch with a soft drink', '2', '15', '1,300.00', '19,500.00']);
    }

    public function test_charge_sheet_requires_a_pricing_permission(): void
    {
        $this->actingAs($this->staffMember('campus-housekeeper', $this->campus()))->get(route('pricing.charge-sheet'))->assertForbidden();
    }
}
