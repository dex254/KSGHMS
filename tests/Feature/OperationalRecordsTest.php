<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\AuditLog;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\Hostel;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Models\Permission;
use App\Models\PricingConfiguration;
use App\Services\Pricing\PriceCatalogue;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\HostelSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperationalRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function cateringPayload(array $overrides = []): array
    {
        return array_merge([
            'campus_id' => $this->campus()->id,
            'reporting_date' => today()->toDateString(),
            'paid_staff' => 40,
            'unpaid_staff' => 10,
            'other_participants' => 25,
            'intent' => 'submit',
        ], $overrides);
    }

    public function test_draft_and_submission_by_different_users_preserve_both_identities(): void
    {
        $campus = $this->campus();
        $creator = $this->staffMember('support-staff', $campus, ['catering.enter']);
        $submitter = $this->staffMember('campus-housekeeper', $campus);

        $this->actingAs($creator)->post(route('catering.store'), $this->cateringPayload(['intent' => 'draft', 'other_participants' => null]))
            ->assertRedirect();

        $record = CateringDailyRecord::sole();
        $this->assertSame(RecordStatus::Draft, $record->status);
        $this->assertSame($creator->id, $record->created_by);
        $this->assertSame($creator->id, $record->entered_by);
        $this->assertNull($record->submitted_by);
        $this->assertNull($record->reviewed_by);
        $this->assertNull($record->approved_by);
        $this->assertSame('CAT-LK-'.today()->format('Ymd'), $record->reference);

        $this->actingAs($submitter)->put(route('catering.update', $record), ['paid_staff' => 40, 'unpaid_staff' => 12, 'other_participants' => 30, 'intent' => 'submit'])
            ->assertRedirect($record->url());

        $record->refresh();
        $this->assertSame(RecordStatus::Submitted, $record->status);
        $this->assertSame($creator->id, $record->created_by);
        $this->assertSame($submitter->id, $record->updated_by);
        $this->assertSame($submitter->id, $record->submitted_by);
        $this->assertNotNull($record->submitted_at);
        $this->assertSame(52, $record->total_staff);
        $this->assertSame(82, $record->total_participants);

        $this->assertSame(['created', 'draft_saved', 'updated', 'submitted'], $record->activity()->pluck('action')->all());
        $this->assertSame([$creator->id, $creator->id, $submitter->id, $submitter->id], $record->activity()->pluck('user_id')->all());

        $this->actingAs($submitter)->get($record->url())->assertOk()
            ->assertSee('Record ownership')->assertSee($creator->name)->assertSee($submitter->name)->assertSee('Activity history');
    }

    public function test_catering_rejects_negative_figures_and_duplicate_daily_reports(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());

        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload(['paid_staff' => -1]))->assertSessionHasErrors('paid_staff');
        $this->assertDatabaseCount('catering_daily_records', 0);

        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload())->assertRedirect();
        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload())->assertSessionHasErrors('reporting_date');
        $this->assertDatabaseCount('catering_daily_records', 1);

        // Future reporting dates are not allowed for daily reports.
        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload(['reporting_date' => today()->addDay()->toDateString()]))
            ->assertSessionHasErrors('reporting_date');
    }

    public function test_catering_participant_categories_determine_other_participants(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        [$a, $b] = OperationalCategory::where('module', 'catering')->take(2)->pluck('id')->all();

        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload([
            'other_participants' => 999,
            'participants' => [$a => 7, $b => 8],
        ]))->assertRedirect();

        $record = CateringDailyRecord::sole();
        $this->assertSame(15, $record->other_participants);
        $this->assertSame(65, $record->total_participants);
        $this->assertSame(2, $record->participantCounts()->count());
    }

    private function housekeepingPayload(array $hostels, array $overrides = []): array
    {
        return array_merge([
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'intent' => 'submit',
            'total_rooms' => 100, 'rooms_out_of_service' => 20, 'hostels' => $hostels,
        ], $overrides);
    }

    private function roomCategory(string $name): OperationalCategory
    {
        return OperationalCategory::where('module', 'housekeeping')->where('name', $name)->firstOrFail();
    }

    /** An active Lower Kabete price list with the given room rates: [category name, basis] => rate. */
    private function lowerKabeteRoomRates(array $rates): void
    {
        $prices = ['operational_cost' => 0];
        foreach ($rates as [$category, $basis, $rate]) {
            $prices[PriceCatalogue::roomKey($this->roomCategory($category)->id, $basis)] = $rate;
        }
        PricingConfiguration::factory()->forModule(OperationalModule::Housekeeping)->active()->withPrices($prices)
            ->create(['campus_id' => $this->campus()->id, 'effective_from' => today()->subMonth()]);
    }

    private function hostel(string $name, array $categories): Hostel
    {
        $hostel = Hostel::factory()->create(['campus_id' => $this->campus()->id, 'name' => $name]);
        $hostel->categories()->attach(collect($categories)->map(fn ($c) => $this->roomCategory($c)->id));

        return $hostel;
    }

    public function test_housekeeping_rooms_are_priced_from_the_campus_rates_and_add_up_to_the_totals(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $deluxe = $this->roomCategory('Deluxe rooms')->id;
        $executive = $this->roomCategory('Executive rooms')->id;
        $this->lowerKabeteRoomRates([
            ['Deluxe rooms', 'half_board', 4600], ['Deluxe rooms', 'bed_only', 2000], ['Deluxe rooms', 'staff', 1000],
            ['Executive rooms', 'full_board', 6000],
        ]);
        $wamalwa = $this->hostel('Wamalwa Hostel', ['Deluxe rooms']);

        $payload = $this->housekeepingPayload([
            $wamalwa->id => ['lines' => [
                // Rates posted from the browser are ignored: they come from the price list.
                ['package' => "{$deluxe}:half_board", 'participant_rooms' => 5, 'staff_rooms' => 2, 'participant_rate' => 1],
                ['package' => "{$deluxe}:bed_only", 'participant_rooms' => 8],
                ['package' => "{$deluxe}:bed_only"],
            ]],
            'new_1' => ['name' => 'Margaret Kobia Hostel', 'category_id' => $executive, 'lines' => [['package' => "{$executive}:full_board", 'participant_rooms' => 10]]],
        ]);

        $this->actingAs($user)->post(route('housekeeping.store'), $payload)->assertRedirect();

        $record = HousekeepingDailyRecord::sole();
        $this->assertSame([23, 2, 25], [$record->participant_rooms, $record->staff_rooms, $record->rooms_occupied]);
        $this->assertSame([80, 55, 31.25], [$record->available_rooms, $record->vacant_rooms, $record->occupancy_rate]);
        $this->assertSame(3, $record->hostelLines()->count());
        // 5 × 4,600 + 2 × 1,000 staff + 8 × 2,000 + 10 × 6,000
        $this->assertSame('101000.00', $record->projected_revenue);
        $this->assertSame([$deluxe, 'half_board', '4600.00', '1000.00'], array_values($record->hostelLines()->where('board_basis', 'half_board')->sole()->only(['category_id', 'board_basis', 'participant_rate', 'staff_rate'])));
        $this->assertSame([$executive], Hostel::firstWhere('name', 'Margaret Kobia Hostel')->categories()->pluck('operational_categories.id')->all());

        $this->actingAs($user)->get($record->url())->assertOk()
            ->assertSeeInOrder(['By hostel', 'Margaret Kobia Hostel', 'Executive rooms · Full board', 'Wamalwa Hostel', 'Deluxe rooms · Half board', 'Wamalwa Hostel total', 'All hostels', '101,000.00']);
    }

    public function test_housekeeping_rejects_impossible_room_counts_and_rooms_without_an_approved_rate(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $deluxe = $this->roomCategory('Deluxe rooms')->id;
        $this->lowerKabeteRoomRates([['Deluxe rooms', 'bed_only', 2000]]);
        $hostel = $this->hostel('Sawe Hostel', ['Deluxe rooms']);
        $lines = fn (array $line) => [$hostel->id => ['lines' => [$line]]];

        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['package' => "{$deluxe}:bed_only", 'participant_rooms' => 81])))
            ->assertSessionHasErrors('rooms_occupied');
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['package' => "{$deluxe}:bed_only", 'participant_rooms' => 1]), ['rooms_out_of_service' => 101]))
            ->assertSessionHasErrors('rooms_out_of_service');
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['participant_rooms' => 3])))
            ->assertSessionHasErrors("hostels.{$hostel->id}.lines.0.package");
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['package' => $this->roomCategory('Executive rooms')->id.':bed_only', 'participant_rooms' => 3])))
            ->assertSessionHasErrors("hostels.{$hostel->id}.lines.0.package");
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['package' => "{$deluxe}:full_board", 'participant_rooms' => 3])))
            ->assertSessionHasErrors("hostels.{$hostel->id}.lines.0.package");
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['package' => "{$deluxe}:bed_only", 'staff_rooms' => 4])))
            ->assertSessionHasErrors("hostels.{$hostel->id}.lines.0.staff_rooms");
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload(['new_1' => ['name' => '', 'lines' => [['package' => "{$deluxe}:bed_only", 'participant_rooms' => 2]]]]))
            ->assertSessionHasErrors(['hostels.new_1.name', 'hostels.new_1.category_id']);

        $this->assertSame(0, HousekeepingDailyRecord::count());

        // A draft may wait for the missing rates.
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload($lines(['package' => "{$deluxe}:full_board", 'staff_rooms' => 4]), ['intent' => 'draft']))->assertRedirect();
        $draft = HousekeepingDailyRecord::sole();
        $this->assertSame(4, $draft->staff_rooms);
        $this->assertNull($draft->hostelLines()->first()->staff_rate);
    }

    public function test_housekeepers_name_a_hostel_once_and_cannot_rename_it_or_use_another_campus_hostel(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $deluxe = $this->roomCategory('Deluxe rooms')->id;
        $this->lowerKabeteRoomRates([['Deluxe rooms', 'bed_breakfast', 2800]]);
        $line = ['package' => "{$deluxe}:bed_breakfast", 'participant_rooms' => 3];

        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload(['new_1' => ['name' => 'Gateere  Hostel', 'category_id' => $deluxe, 'lines' => [$line]]]))->assertRedirect();
        $hostel = Hostel::sole();
        $this->assertSame([$this->campus()->id, $user->id, 'Gateere Hostel'], [$hostel->campus_id, $hostel->created_by, $hostel->name]);

        $this->actingAs($user)->get(route('housekeeping.create', ['date' => today()->subDay()->toDateString()]))->assertOk()
            ->assertSee('Gateere Hostel')->assertSee('Deluxe rooms · Bed and breakfast · KES 2,800')
            ->assertDontSee('Reporting officer')->assertDontSee('Entered by');

        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload(
            [$hostel->id => ['name' => 'Renamed Hostel', 'category_id' => $this->roomCategory('Executive rooms')->id, 'lines' => [$line]]], ['reporting_date' => today()->subDay()->toDateString()],
        ))->assertRedirect();
        $this->assertSame('Gateere Hostel', $hostel->fresh()->name);
        $this->assertSame([$deluxe], $hostel->categories()->pluck('operational_categories.id')->all());

        $mombasa = Hostel::factory()->create(['campus_id' => $this->campus('MSA')->id]);
        $this->actingAs($user)->post(route('housekeeping.store'), $this->housekeepingPayload(
            [$mombasa->id => ['lines' => [$line]]], ['reporting_date' => today()->subDays(2)->toDateString()],
        ))->assertSessionHasErrors("hostels.{$mombasa->id}");
    }

    public function test_administrators_rename_hostels_and_change_their_room_categories(): void
    {
        $admin = $this->staffMember('super-admin');
        $campus = $this->campus();
        $first = $this->hostel('Wamalwa Hostl', ['Deluxe rooms']);
        $second = $this->hostel('Kenyatta Hostel', ['Standard rooms']);
        $executive = $this->roomCategory('Executive rooms')->id;
        $campusFields = ['name' => $campus->name, 'code' => $campus->code];
        $hostels = fn (string $firstName, array $firstCategories) => ['hostels' => [
            $first->id => ['name' => $firstName, 'categories' => $firstCategories],
            $second->id => ['name' => 'Kenyatta Hostel', 'categories' => [$this->roomCategory('Standard rooms')->id]],
        ]];

        $this->actingAs($admin)->get(route('admin.campuses.edit', $campus))->assertOk()->assertSee('Wamalwa Hostl');

        $this->actingAs($admin)->put(route('admin.campuses.update', $campus), $campusFields + $hostels('Kenyatta hostel', [$executive]))
            ->assertSessionHasErrors('hostels.'.$first->id.'.name');
        $this->actingAs($admin)->put(route('admin.campuses.update', $campus), $campusFields + $hostels('Wamalwa Hostel', []))
            ->assertSessionHasErrors('hostels.'.$first->id.'.categories');

        $this->actingAs($admin)->put(route('admin.campuses.update', $campus), $campusFields + $hostels('Wamalwa Hostel', [$this->roomCategory('Deluxe rooms')->id, $executive]))
            ->assertRedirect(route('campuses.show', $campus));
        $this->assertSame('Wamalwa Hostel', $first->fresh()->name);
        $this->assertSame(['Deluxe rooms', 'Executive rooms'], $first->categories()->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'campus_updated', 'auditable_id' => $campus->id]);
    }

    public function test_charge_sheet_hostels_are_seeded_with_their_room_categories(): void
    {
        $this->seed(HostelSeeder::class);
        $this->seed(HostelSeeder::class);

        $this->assertSame(['Gateere Hostel', 'Margaret Kobia Hostel', 'Mekatilili Hostel', 'Sawe Hostel', 'Wamalwa Hostel'], $this->campus()->hostels()->pluck('name')->all());
        $this->assertSame(['Executive rooms'], Hostel::firstWhere('name', 'Margaret Kobia Hostel')->categories()->pluck('name')->all());
        $this->assertCount(4, Hostel::firstWhere('name', 'Ultra-Modern Complex')->categories);
        $this->assertSame(0, Hostel::where('campus_id', $this->campus('HQ')->id)->count());
    }

    public function test_multiple_conferences_can_be_registered_on_the_same_date(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $payload = fn (string $name) => [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'intent' => 'submit',
            'name' => $name, 'organiser' => 'Directorate of Training', 'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(2)->toDateString(), 'venue' => 'Main Hall', 'ksg_participants' => 12,
            'external_participants' => 30, 'conference_status' => 'confirmed', 'catering_required' => 1, 'lunch_count' => 42,
        ];

        $this->actingAs($user)->post(route('conferences.store'), $payload('Leadership Forum'))->assertRedirect();
        $this->actingAs($user)->post(route('conferences.store'), $payload('Finance Workshop'))->assertRedirect();

        $this->assertSame(2, ConferenceRecord::count());
        $this->assertSame(['CNF-LK-'.today()->format('Ymd').'-001', 'CNF-LK-'.today()->format('Ymd').'-002'], ConferenceRecord::orderBy('id')->pluck('reference')->all());
        $conference = ConferenceRecord::first();
        $this->assertSame(42, $conference->total_participants);
        $this->assertSame(3, $conference->number_of_days);
        $this->assertSame('ongoing', $conference->timeline());

        $this->actingAs($user)->post(route('conferences.store'), ['end_date' => today()->subDay()->toDateString()] + $payload('Bad dates'))
            ->assertSessionHasErrors('end_date');
    }

    public function test_hospitality_records_capture_beneficiaries(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());

        $this->actingAs($user)->post(route('hospitality.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'intent' => 'submit',
            'category_id' => OperationalCategory::where('module', 'hospitality')->value('id'),
            'service_description' => 'Reception for visiting delegation', 'guests_served' => 5, 'ksg_staff_served' => 4,
            'external_guests_served' => 11, 'additional_costs' => 5000,
        ])->assertRedirect();

        $record = HospitalityRecord::sole();
        $this->assertSame(20, $record->total_beneficiaries);
        // Costs need the hospitality.costs permission.
        $this->assertNull($record->additional_costs);
        $this->assertStringStartsWith('HSP-LK-', $record->reference);
    }

    public function test_campus_users_cannot_access_other_campuses(): void
    {
        $lowerKabete = $this->staffMember('campus-housekeeper', $this->campus('LK'));
        $mombasaRecord = CateringDailyRecord::factory()->create(['campus_id' => $this->campus('MSA')->id]);

        $this->actingAs($lowerKabete)->get($mombasaRecord->url())->assertForbidden();
        $this->actingAs($lowerKabete)->get(route('campuses.show', $this->campus('MSA')))->assertForbidden();
        $this->actingAs($lowerKabete)->post(route('catering.store'), $this->cateringPayload(['campus_id' => $this->campus('MSA')->id]))->assertForbidden();
        $this->actingAs($lowerKabete)->get(route('catering.index'))->assertOk()->assertDontSee($mombasaRecord->reference);
    }

    public function test_records_are_always_attributed_to_the_signed_in_user(): void
    {
        $campus = $this->campus();
        $housekeeper = $this->staffMember('campus-housekeeper', $campus);
        $officer = $this->staffMember('support-staff', $campus, ['catering.enter']);

        $this->actingAs($housekeeper)->post(route('catering.store'), $this->cateringPayload(['responsible_staff_id' => $officer->id, 'intent' => 'draft']))->assertRedirect();
        $record = CateringDailyRecord::sole();
        $this->assertSame([$housekeeper->id, $housekeeper->id], [$record->responsible_staff_id, $record->entered_by]);

        // Editing keeps the officer who created the record.
        $this->actingAs($housekeeper)->put(route('catering.update', $record), ['paid_staff' => 1, 'unpaid_staff' => 1, 'other_participants' => 1, 'responsible_staff_id' => $officer->id, 'intent' => 'submit'])
            ->assertRedirect($record->url());
        $this->assertSame($housekeeper->id, $record->fresh()->responsible_staff_id);
    }

    public function test_support_staff_only_reach_the_modules_assigned_to_them(): void
    {
        $user = $this->staffMember('support-staff', $this->campus());

        $this->actingAs($user)->get(route('catering.index'))->assertForbidden();
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(route('catering.index'));

        $user->directPermissions()->attach(Permission::firstWhere('key', 'catering.enter'));

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee(route('catering.index'));
        $this->actingAs($user)->get(route('catering.create'))->assertOk()->assertSee('Daily Catering Entry')->assertSee($user->name);
        $this->actingAs($user)->get(route('housekeeping.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.staff.index'))->assertForbidden();
    }

    public function test_every_form_page_renders(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());

        foreach (['catering', 'housekeeping', 'hospitality', 'conferences'] as $prefix) {
            $this->actingAs($user)->get(route($prefix.'.create'))->assertOk()->assertSee('Save as draft')->assertSee('Lower Kabete Campus');
            $this->actingAs($user)->get(route($prefix.'.index'))->assertOk();
        }
        $this->actingAs($user)->get(route('submissions.index'))->assertOk();
        $this->actingAs($user)->get(route('submissions.drafts'))->assertOk();
        $this->actingAs($user)->get(route('submissions.history'))->assertOk();
    }

    public function test_submission_history_lists_records_across_modules(): void
    {
        $campus = $this->campus();
        $user = $this->staffMember('campus-housekeeper', $campus);
        CateringDailyRecord::factory()->create(['campus_id' => $campus->id, 'created_by' => $user->id, 'submitted_by' => $user->id]);
        ConferenceRecord::factory()->create(['campus_id' => $campus->id, 'created_by' => $user->id, 'submitted_by' => $user->id]);
        $draft = HospitalityRecord::factory()->draft()->create(['campus_id' => $campus->id, 'created_by' => $user->id]);

        $this->actingAs($user)->get(route('submissions.index'))->assertOk()->assertSee('Catering')->assertSee('Conference')->assertSee($draft->reference);
        $this->actingAs($user)->get(route('submissions.drafts'))->assertOk()->assertSee($draft->reference);
        $this->actingAs($user)->get(route('submissions.history'))->assertOk()->assertDontSee($draft->reference);
        $this->actingAs($user)->get(route('submissions.index', ['module' => 'catering']))->assertOk()->assertDontSee($draft->reference);
    }

    public function test_audit_log_entries_cannot_be_changed_or_deleted(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload())->assertRedirect();
        $entry = AuditLog::first();

        $this->expectException(\LogicException::class);
        $entry->forceFill(['action' => 'tampered'])->save();
    }

    public function test_audit_log_is_protected_at_database_level(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $this->actingAs($user)->post(route('catering.store'), $this->cateringPayload())->assertRedirect();

        $this->expectException(QueryException::class);
        DB::table('audit_logs')->delete();
    }
}
