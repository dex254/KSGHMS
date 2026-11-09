<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Enums\RecordStatus;
use App\Models\CateringDailyRecord;
use App\Models\CorrectionRequest;
use App\Models\RecordAmendment;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrectionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function submittedRecord($user): CateringDailyRecord
    {
        $this->actingAs($user)->post(route('catering.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->subDays(2)->toDateString(),
            'paid_staff' => 40, 'unpaid_staff' => 10, 'other_participants' => 25, 'intent' => 'submit',
        ])->assertRedirect();

        return CateringDailyRecord::sole();
    }

    public function test_records_lock_after_the_deadline_and_cannot_be_edited(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $record = $this->submittedRecord($housekeeper);
        $this->assertTrue($record->is_late);

        $this->artisan('ksg:lock-records')->assertSuccessful();
        $record->refresh();

        $this->assertSame(RecordStatus::Locked, $record->status);
        $this->assertNotNull($record->locked_at);
        $this->actingAs($housekeeper)->get(route('catering.edit', $record))->assertRedirect($record->url());
        $this->actingAs($housekeeper)->put(route('catering.update', $record), ['paid_staff' => 1, 'unpaid_staff' => 1, 'other_participants' => 1, 'intent' => 'submit'])->assertForbidden();
        $this->assertSame(40, $record->fresh()->paid_staff);
    }

    public function test_records_before_the_deadline_stay_open(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $this->actingAs($housekeeper)->post(route('catering.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'paid_staff' => 1, 'unpaid_staff' => 1, 'other_participants' => 1, 'intent' => 'submit',
        ]);

        $this->artisan('ksg:lock-records');
        $this->assertNull(CateringDailyRecord::sole()->locked_at);

        $this->travelTo(today()->addDay()->setTime(8, 1));
        $this->artisan('ksg:lock-records');
        $this->assertNotNull(CateringDailyRecord::sole()->locked_at);
    }

    public function test_approved_correction_is_applied_and_original_values_preserved(): void
    {
        $campus = $this->campus();
        $housekeeper = $this->staffMember('campus-housekeeper', $campus);
        $head = $this->staffMember('head-of-housekeeping');
        $record = $this->submittedRecord($housekeeper);
        $this->artisan('ksg:lock-records');

        $this->actingAs($housekeeper)->post(route('corrections.store', ['catering', $record->id]), [
            'proposed' => ['paid_staff' => 45, 'unpaid_staff' => ''],
            'reason' => 'Late meal tickets from the evening shift were not counted.',
        ])->assertRedirect();

        $correction = CorrectionRequest::sole();
        $this->assertSame(['paid_staff' => 40], $correction->original_values);
        $this->assertSame(['paid_staff' => 45], $correction->proposed_values);
        $this->assertSame(RecordStatus::CorrectionRequested, $record->fresh()->status);
        $this->assertSame(1, $head->notifications()->where('type', 'correction_request')->count());

        // The requester cannot approve their own request.
        $this->actingAs($housekeeper)->post(route('corrections.approve', $correction))->assertForbidden();

        $this->actingAs($head)->post(route('corrections.approve', $correction), ['decision_notes' => 'Verified against tickets.'])->assertRedirect();
        $this->assertSame(CorrectionStatus::Approved, $correction->fresh()->status);
        $this->assertSame($head->id, $correction->fresh()->decided_by);
        $this->assertSame(1, $housekeeper->notifications()->where('type', 'correction_approved')->count());

        $this->actingAs($housekeeper)->post(route('corrections.apply', $correction), ['proposed' => ['paid_staff' => 45]])->assertRedirect($record->url());

        $record->refresh();
        $this->assertSame(45, $record->paid_staff);
        $this->assertSame(80, $record->total_participants);
        $this->assertSame(RecordStatus::Amended, $record->status);
        $this->assertSame($housekeeper->id, $record->updated_by);

        $amendment = RecordAmendment::sole();
        $this->assertSame(['paid_staff' => 40], $amendment->original_values);
        $this->assertSame(['paid_staff' => 45], $amendment->amended_values);
        $this->assertSame($head->id, $amendment->approved_by);
        $this->assertSame($housekeeper->id, $amendment->amended_by);
        $this->assertSame(CorrectionStatus::Applied, $correction->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'amended', 'record_reference' => $record->reference]);

        $this->actingAs($head)->get($record->url())->assertOk()->assertSee('Amendment history')->assertSee('Applied amendment');
    }

    public function test_rejected_correction_keeps_the_record_locked_and_unchanged(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $deputy = $this->staffMember('deputy-director-housekeeping');
        $record = $this->submittedRecord($housekeeper);
        $this->artisan('ksg:lock-records');

        $this->actingAs($housekeeper)->post(route('corrections.store', ['catering', $record->id]), [
            'proposed' => ['unpaid_staff' => 2], 'reason' => 'Typing error on unpaid staff figure.',
        ]);
        $correction = CorrectionRequest::sole();

        $this->actingAs($deputy)->post(route('corrections.reject', $correction), ['decision_notes' => ''])->assertSessionHasErrors('decision_notes');
        $this->actingAs($deputy)->post(route('corrections.reject', $correction), ['decision_notes' => 'Figures match the sign-in sheet.'])->assertRedirect();

        $record->refresh();
        $this->assertSame(RecordStatus::Locked, $record->status);
        $this->assertSame(10, $record->unpaid_staff);
        $this->assertSame(CorrectionStatus::Rejected, $correction->fresh()->status);
        $this->assertSame(1, $housekeeper->notifications()->where('type', 'correction_rejected')->count());
        $this->actingAs($housekeeper)->get(route('corrections.amend', $correction))->assertForbidden();
    }

    public function test_corrections_must_change_something_and_stay_consistent(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $record = $this->submittedRecord($housekeeper);
        $this->artisan('ksg:lock-records');

        $this->actingAs($housekeeper)->post(route('corrections.store', ['catering', $record->id]), [
            'proposed' => ['paid_staff' => 40], 'reason' => 'No actual change here at all.',
        ])->assertSessionHasErrors('proposed');

        $this->actingAs($housekeeper)->post(route('corrections.store', ['catering', $record->id]), [
            'proposed' => ['paid_staff' => -5], 'reason' => 'Negative figure should be rejected.',
        ])->assertSessionHasErrors('proposed.paid_staff');

        $this->assertDatabaseCount('correction_requests', 0);
    }

    public function test_management_can_review_approve_and_return_records(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $head = $this->staffMember('head-of-housekeeping');
        $this->actingAs($housekeeper)->post(route('catering.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'paid_staff' => 1, 'unpaid_staff' => 1, 'other_participants' => 1, 'intent' => 'submit',
        ]);
        $record = CateringDailyRecord::sole();
        $this->assertSame(1, $head->notifications()->where('type', 'report_received')->count());

        $this->actingAs($housekeeper)->post(route('catering.approve', $record))->assertForbidden();
        $this->actingAs($head)->post(route('catering.review', $record))->assertRedirect();
        $this->assertSame($head->id, $record->fresh()->reviewed_by);

        $this->actingAs($head)->post(route('catering.reject', $record), ['reason' => 'Unpaid figure looks wrong'])->assertRedirect();
        $record->refresh();
        $this->assertSame(RecordStatus::Rejected, $record->status);
        $this->assertSame($head->id, $record->rejected_by);

        // Returned record can be corrected and resubmitted by the campus.
        $this->actingAs($housekeeper)->put(route('catering.update', $record), ['paid_staff' => 1, 'unpaid_staff' => 3, 'other_participants' => 1, 'intent' => 'submit'])->assertRedirect();
        $this->assertSame(RecordStatus::Submitted, $record->fresh()->status);

        $this->actingAs($head)->post(route('catering.approve', $record))->assertRedirect();
        $this->assertSame($head->id, $record->fresh()->approved_by);
        $this->assertSame(RecordStatus::Approved, $record->fresh()->status);
    }
}
