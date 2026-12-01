<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use App\Models\AuditLog;
use App\Models\CateringDailyRecord;
use App\Models\PricingConfiguration;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    /** @return array<string, mixed> */
    private function cateringPrices(float $paid = 500, float $unpaid = 0, float $other = 700): array
    {
        return [
            'paid_staff' => ['unit_price' => $paid],
            'unpaid_staff' => ['unit_price' => $unpaid],
            'other_participants' => ['unit_price' => $other],
        ];
    }

    private function activeCatering(string $campus, array $prices, string $from = '-30 days'): PricingConfiguration
    {
        return PricingConfiguration::factory()->active()->withPrices($prices)->create([
            'campus_id' => $this->campus($campus)->id,
            'effective_from' => today()->modify($from),
        ]);
    }

    public function test_prices_are_configured_submitted_approved_and_activated_by_authorised_officers(): void
    {
        $configurer = $this->staffMember('head-of-housekeeping');
        $approver = $this->staffMember('head-of-housekeeping');

        $this->actingAs($configurer)->post(route('pricing.store'), [
            'campus_id' => $this->campus()->id,
            'module' => 'catering',
            'effective_from' => today()->addDay()->toDateString(),
            'prices' => $this->cateringPrices(),
            'intent' => 'submit',
        ])->assertRedirect();

        $configuration = PricingConfiguration::sole();
        $this->assertSame(PricingStatus::PendingApproval, $configuration->status);
        $this->assertSame($configurer->id, $configuration->configured_by);
        $this->assertSame('PRC-LK-CAT-'.str_pad((string) $configuration->id, 5, '0', STR_PAD_LEFT), $configuration->reference);
        $this->assertSame(['other_participants' => 700.0, 'paid_staff' => 500.0, 'unpaid_staff' => 0.0], collect($configuration->rates())->sortKeys()->all());

        // The configuring officer cannot approve their own prices.
        $this->actingAs($configurer)->post(route('pricing.approve', $configuration))->assertForbidden();

        $this->actingAs($approver)->post(route('pricing.approve', $configuration))->assertRedirect();
        $this->actingAs($approver)->post(route('pricing.activate', $configuration))->assertRedirect();

        $configuration->refresh();
        $this->assertSame(PricingStatus::Active, $configuration->status);
        $this->assertSame($approver->id, $configuration->approved_by);
        $this->assertSame($approver->id, $configuration->activated_by);
        $this->assertSame('Scheduled', $configuration->phase());
        $this->assertSame(['pricing_created', 'pricing_submitted', 'pricing_approved', 'pricing_activated'], $configuration->activity()->pluck('action')->all());
    }

    public function test_super_administrator_may_approve_prices_they_configured(): void
    {
        $admin = $this->staffMember('super-admin');
        $configuration = PricingConfiguration::factory()->pending()->withPrices(['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 700])
            ->create(['campus_id' => $this->campus()->id, 'configured_by' => $admin->id]);

        $this->actingAs($admin)->post(route('pricing.approve', $configuration))->assertRedirect();

        $this->assertSame(PricingStatus::Approved, $configuration->refresh()->status);
    }

    public function test_prices_cannot_start_in_the_past_and_submission_requires_every_fixed_price(): void
    {
        $user = $this->staffMember('head-of-housekeeping');
        $payload = ['campus_id' => $this->campus()->id, 'module' => 'catering', 'effective_from' => today()->toDateString(), 'intent' => 'submit'];

        $this->actingAs($user)->post(route('pricing.store'), ['effective_from' => today()->subDay()->toDateString(), 'prices' => $this->cateringPrices()] + $payload)
            ->assertSessionHasErrors(['effective_from' => 'Prices cannot apply retroactively. Choose a start date from today onwards.']);

        $this->actingAs($user)->post(route('pricing.store'), ['prices' => ['paid_staff' => ['unit_price' => 500]]] + $payload)
            ->assertSessionHasErrors(['prices.unpaid_staff.unit_price' => 'Enter a price (0 if not charged) to submit for approval.']);

        $this->actingAs($user)->post(route('pricing.store'), ['prices' => $this->cateringPrices(paid: -5)] + $payload)
            ->assertSessionHasErrors(['prices.paid_staff.unit_price' => 'A price cannot be negative.']);

        $this->assertDatabaseCount('pricing_configurations', 0);

        // A draft may be saved with prices still missing.
        $this->actingAs($user)->post(route('pricing.store'), ['prices' => ['paid_staff' => ['unit_price' => 500]], 'intent' => 'draft'] + $payload)
            ->assertRedirect();
        $this->assertSame(PricingStatus::Draft, PricingConfiguration::sole()->status);
    }

    public function test_activation_ends_the_current_prices_and_replaces_scheduled_ones(): void
    {
        $approver = $this->staffMember('head-of-housekeeping');
        $current = $this->activeCatering('LK', ['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 700]);
        $scheduled = $this->activeCatering('LK', ['paid_staff' => 900, 'unpaid_staff' => 0, 'other_participants' => 900], '+20 days');
        $otherCampus = $this->activeCatering('MSA', ['paid_staff' => 650, 'unpaid_staff' => 0, 'other_participants' => 800]);
        $new = PricingConfiguration::factory()->withPrices(['paid_staff' => 550, 'unpaid_staff' => 0, 'other_participants' => 750])
            ->create(['campus_id' => $this->campus()->id, 'status' => PricingStatus::Approved, 'effective_from' => today()->addDays(10)]);

        $this->actingAs($approver)->post(route('pricing.activate', $new))->assertRedirect();

        $this->assertSame(today()->addDays(9)->toDateString(), $current->refresh()->effective_to->toDateString());
        $this->assertSame(PricingStatus::Active, $current->status);
        $this->assertSame(PricingStatus::Superseded, $scheduled->refresh()->status);
        $this->assertNull($otherCampus->refresh()->effective_to);
        $this->assertSame(PricingStatus::Active, $new->refresh()->status);
    }

    public function test_only_draft_or_returned_prices_can_be_edited_and_returned_prices_keep_the_reason(): void
    {
        $configurer = $this->staffMember('head-of-housekeeping');
        $approver = $this->staffMember('head-of-housekeeping');
        $configuration = PricingConfiguration::factory()->pending()->withPrices(['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 700])
            ->create(['campus_id' => $this->campus()->id, 'configured_by' => $configurer->id, 'effective_from' => today()->addDay()]);

        $this->actingAs($configurer)->get(route('pricing.edit', $configuration))->assertForbidden();

        $this->actingAs($approver)->post(route('pricing.reject', $configuration), ['reason' => 'Paid staff rate is too high.'])->assertRedirect();
        $this->assertSame(PricingStatus::Rejected, $configuration->refresh()->status);
        $this->assertSame('Paid staff rate is too high.', $configuration->rejection_reason);
        $this->actingAs($configurer)->get(route('pricing.edit', $configuration))->assertOk()->assertSee('Paid staff rate is too high.');

        $this->actingAs($configurer)->put(route('pricing.update', $configuration), [
            'effective_from' => today()->addDay()->toDateString(),
            'prices' => $this->cateringPrices(paid: 450),
            'intent' => 'submit',
        ])->assertRedirect($configuration->url());

        $configuration->refresh();
        $this->assertSame(PricingStatus::PendingApproval, $configuration->status);
        $this->assertSame(450.0, $configuration->rates()['paid_staff']);
        $this->assertNull($configuration->rejection_reason);
    }

    public function test_pricing_requires_a_pricing_permission_and_view_only_officers_cannot_configure(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $deputy = $this->staffMember('deputy-director-housekeeping');

        $this->actingAs($housekeeper)->get(route('pricing.index'))->assertForbidden();

        $this->actingAs($deputy)->get(route('pricing.index'))->assertOk();
        $this->actingAs($deputy)->get(route('pricing.create'))->assertForbidden();
        $this->actingAs($deputy)->post(route('pricing.store'), [
            'campus_id' => $this->campus()->id, 'module' => 'catering', 'effective_from' => today()->toDateString(),
            'prices' => $this->cateringPrices(), 'intent' => 'draft',
        ])->assertForbidden();
        $this->assertDatabaseCount('pricing_configurations', 0);
    }

    public function test_management_overview_compares_campus_prices_and_totals_projected_financials(): void
    {
        $manager = $this->staffMember('head-of-housekeeping');
        $lk = $this->activeCatering('LK', ['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 700]);
        $this->activeCatering('MSA', ['paid_staff' => 650, 'unpaid_staff' => 0, 'other_participants' => 700]);
        CateringDailyRecord::factory()->create([
            'campus_id' => $this->campus()->id, 'reporting_date' => today(), 'projected_cost' => 12345.5,
            'pricing_configuration_id' => $lk->id, 'pricing_snapshot' => ['configuration' => [], 'terms' => [], 'lines' => []],
        ]);

        $this->actingAs($manager)->get(route('pricing.index', ['module' => 'catering']))->assertOk()
            ->assertSeeInOrder(['Food cost – paid KSG staff', '500.00', '650.00', '150.00'])
            ->assertSee('Upcoming price changes')
            ->assertSee('12,345.50');

        $this->actingAs($manager)->get(route('pricing.history', ['campus_id' => $this->campus()->id]))->assertOk()
            ->assertSee($lk->reference)->assertDontSee(PricingConfiguration::where('campus_id', $this->campus('MSA')->id)->value('reference'));

        // "Update future prices" starts from the prices currently in effect.
        $this->actingAs($manager)->get(route('pricing.create', ['campus_id' => $this->campus()->id, 'module' => 'catering']))->assertOk()
            ->assertSee('Pre-filled from the prices currently in effect ('.$lk->reference.')', false)
            ->assertSee('value="500.00"', false);
    }

    public function test_price_list_page_shows_changes_against_previous_prices_and_their_financial_effect(): void
    {
        $manager = $this->staffMember('head-of-housekeeping');
        $this->activeCatering('LK', ['paid_staff' => 500, 'unpaid_staff' => 0, 'other_participants' => 700]);
        $proposed = PricingConfiguration::factory()->pending()->withPrices(['paid_staff' => 600, 'unpaid_staff' => 0, 'other_participants' => 700])
            ->create(['campus_id' => $this->campus()->id, 'effective_from' => today()->addDay()]);
        CateringDailyRecord::factory()->create([
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->subDays(2),
            'paid_staff' => 10, 'unpaid_staff' => 0, 'other_participants' => 0,
        ]);

        $this->actingAs($manager)->get($proposed->url())->assertOk()
            ->assertSee('+100.00 (+20.0%)')
            ->assertSeeInOrder(['Projected cost', 'KES 5,000.00', 'KES 6,000.00', '+KES 1,000.00']);
    }

    public function test_campus_limited_officer_cannot_open_another_campus_prices(): void
    {
        $officer = $this->staffMember('campus-housekeeper', $this->campus(), ['pricing.view']);
        $mombasa = $this->activeCatering('MSA', ['paid_staff' => 650, 'unpaid_staff' => 0, 'other_participants' => 800]);

        $this->actingAs($officer)->get($mombasa->url())->assertForbidden();
        $this->actingAs($officer)->get(route('pricing.campus', $this->campus('MSA')))->assertForbidden();
        $this->actingAs($officer)->get(route('pricing.campus', $this->campus()))->assertOk();
    }

    public function test_discarding_a_draft_is_audited(): void
    {
        $user = $this->staffMember('head-of-housekeeping');
        $draft = PricingConfiguration::factory()->withPrices(['paid_staff' => 500])
            ->create(['campus_id' => $this->campus()->id, 'configured_by' => $user->id, 'module' => OperationalModule::Catering]);

        $this->actingAs($user)->delete(route('pricing.destroy', $draft))->assertRedirect(route('pricing.campus', $this->campus()));

        $this->assertModelMissing($draft);
        $this->assertTrue(AuditLog::where('action', 'pricing_discarded')->where('record_reference', $draft->reference)->exists());
    }
}
