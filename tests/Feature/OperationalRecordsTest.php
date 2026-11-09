<?php

namespace Tests\Feature;

use App\Enums\RecordStatus;
use App\Models\AuditLog;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Models\Permission;
use Database\Seeders\AccessControlSeeder;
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

    public function test_housekeeping_calculates_occupancy_and_rejects_impossible_room_counts(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        $payload = ['campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'intent' => 'submit',
            'total_rooms' => 100, 'rooms_out_of_service' => 20, 'rooms_occupied' => 60, 'rooms_slept_in' => 55];

        $this->actingAs($user)->post(route('housekeeping.store'), ['rooms_occupied' => 81] + $payload)->assertSessionHasErrors('rooms_occupied');
        $this->actingAs($user)->post(route('housekeeping.store'), ['rooms_slept_in' => 61] + $payload)->assertSessionHasErrors('rooms_slept_in');
        $this->actingAs($user)->post(route('housekeeping.store'), ['rooms_out_of_service' => 101] + $payload)->assertSessionHasErrors('rooms_out_of_service');

        $this->actingAs($user)->post(route('housekeeping.store'), $payload)->assertRedirect();

        $record = HousekeepingDailyRecord::sole();
        $this->assertSame(80, $record->available_rooms);
        $this->assertSame(20, $record->vacant_rooms);
        $this->assertSame(75.0, $record->occupancy_rate);
        $this->assertSame(55, $record->rooms_slept_in);
    }

    public function test_housekeeping_room_categories_drive_the_totals(): void
    {
        $user = $this->staffMember('campus-housekeeper', $this->campus());
        [$single, $double] = OperationalCategory::where('module', 'housekeeping')->take(2)->pluck('id')->all();

        $this->actingAs($user)->post(route('housekeeping.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(), 'intent' => 'submit',
            'total_rooms' => 1, 'rooms_out_of_service' => 0, 'rooms_occupied' => 0, 'rooms_slept_in' => 0,
            'rooms' => [
                $single => ['total_rooms' => 30, 'rooms_out_of_service' => 2, 'rooms_occupied' => 20, 'rooms_slept_in' => 18],
                $double => ['total_rooms' => 20, 'rooms_out_of_service' => 0, 'rooms_occupied' => 10, 'rooms_slept_in' => 10],
            ],
        ])->assertRedirect();

        $record = HousekeepingDailyRecord::sole();
        $this->assertSame([50, 2, 30, 28], [$record->total_rooms, $record->rooms_out_of_service, $record->rooms_occupied, $record->rooms_slept_in]);
        $this->assertSame(2, $record->roomFigures()->count());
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

    public function test_entry_on_behalf_is_recorded_and_ordinary_users_cannot_impersonate(): void
    {
        $campus = $this->campus();
        $housekeeper = $this->staffMember('campus-housekeeper', $campus);
        $officer = $this->staffMember('support-staff', $campus, ['catering.enter']);

        $this->actingAs($housekeeper)->post(route('catering.store'), $this->cateringPayload(['responsible_staff_id' => $officer->id]))->assertRedirect();
        $record = CateringDailyRecord::sole();
        $this->assertSame($officer->id, $record->responsible_staff_id);
        $this->assertSame($housekeeper->id, $record->entered_by);
        $this->assertSame($housekeeper->id, $record->submitted_by);

        $this->actingAs($officer)->post(route('catering.store'), $this->cateringPayload(['reporting_date' => today()->subDay()->toDateString(), 'responsible_staff_id' => $housekeeper->id]))->assertRedirect();
        $this->assertSame($officer->id, CateringDailyRecord::latest('id')->first()->responsible_staff_id);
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
