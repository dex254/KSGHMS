<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Jobs\DeliverScheduledReport;
use App\Mail\ScheduledReportMail;
use App\Models\Campus;
use App\Models\CateringDailyRecord;
use App\Models\GeneratedReport;
use App\Models\Permission;
use App\Models\ReportDistributionLog;
use App\Models\ReportSchedule;
use App\Models\Role;
use App\Models\RoleCentre;
use App\Models\Setting;
use App\Notifications\SystemNotification;
use App\Services\Notifier;
use App\Services\Reporting\ReportScheduleRunner;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationsAndSchedulingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_notifications_can_be_read_and_open_the_related_record(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus());
        $head = $this->staffMember('head-of-housekeeping');
        $this->actingAs($housekeeper)->post(route('catering.store'), [
            'campus_id' => $this->campus()->id, 'reporting_date' => today()->toDateString(),
            'paid_staff' => 1, 'unpaid_staff' => 1, 'other_participants' => 1, 'intent' => 'submit',
        ]);
        $record = CateringDailyRecord::sole();
        $notification = $head->unreadNotifications()->sole();

        $this->actingAs($head)->get(route('dashboard'))->assertSee('Notifications, 1 unread');
        $this->actingAs($head)->get(route('notifications'))->assertOk()->assertSee('Catering report received')->assertSee('bg-ksg-lime-50', false);

        $this->actingAs($head)->get(route('notifications.open', $notification->id))->assertRedirect($record->url());
        $this->assertNotNull($notification->fresh()->read_at);

        // Someone else's notification cannot be opened.
        $this->actingAs($housekeeper)->get(route('notifications.open', $notification->id))->assertNotFound();
    }

    public function test_mark_all_notifications_as_read(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        app(Notifier::class)->send($head, 'system_alert', 'One', 'First');
        app(Notifier::class)->send($head, 'system_alert', 'Two', 'Second');

        $this->actingAs($head)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $head->unreadNotifications()->count());
    }

    public function test_schedule_generates_reports_and_delivers_them_to_management(): void
    {
        Storage::fake('local');
        Mail::fake();
        $head = $this->staffMember('head-of-housekeeping');
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus()->id, 'reporting_date' => today()->subDay()]);
        $schedule = ReportSchedule::firstWhere('name', 'Daily campus and consolidated reports');

        $batch = app(ReportScheduleRunner::class)->run($schedule);

        // 6 campuses individual + 1 consolidated, in Excel and PDF.
        $this->assertSame(14, GeneratedReport::where('batch', $batch)->where('status', 'generated')->count());
        GeneratedReport::where('batch', $batch)->each(fn ($r) => Storage::disk('local')->assertExists($r->path));

        $log = ReportDistributionLog::where('batch', $batch)->where('recipient_user_id', $head->id)->sole();
        $this->assertSame('sent', $log->status);
        Mail::assertSent(ScheduledReportMail::class, fn ($mail) => $mail->hasTo($head->email) && $mail->reports->count() === 14);
        $this->assertSame(1, $head->notifications()->where('type', 'report_delivered')->count());

        $reports = GeneratedReport::where('batch', $batch)->get();
        $html = (new ScheduledReportMail($schedule->name, 'Yesterday', $head->name, $reports))->render();
        $this->assertStringContainsString(route('scheduler.download', $reports->first()), $html);
        $this->assertStringContainsString(route('scheduler.batch', $batch), $html);
        $this->assertStringContainsString('Powered by Dex Labs Solutions', $html);

        $this->actingAs($head)->get(route('scheduler.batch', $batch))->assertOk()->assertSee('Delivery status');
        $this->actingAs($head)->get(route('scheduler.download', GeneratedReport::where('batch', $batch)->first()))->assertOk();
    }

    public function test_persistent_delivery_failure_is_recorded_and_reported(): void
    {
        $admin = $this->staffMember('super-admin');
        $log = new ReportDistributionLog;
        $log->forceFill(['batch' => (string) Str::uuid(), 'recipient_email' => 'someone@ksg.ac.ke', 'status' => 'pending', 'attempts' => 3])->save();

        (new DeliverScheduledReport($log->id))->failed(new \RuntimeException('SMTP connection refused'));

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertStringContainsString('SMTP', $log->fresh()->last_error);
        $this->assertSame(1, $admin->notifications()->where('type', 'report_failed')->count());
    }

    public function test_default_schedule_runs_at_eight_in_the_morning(): void
    {
        $this->travelTo(Carbon::parse('2026-11-09 07:30', 'Africa/Nairobi'));
        $schedule = ReportSchedule::firstWhere('name', 'Daily campus and consolidated reports');
        $runner = app(ReportScheduleRunner::class);

        $this->assertSame('2026-11-09 08:00', $runner->nextRun($schedule, now())->format('Y-m-d H:i'));
        $this->assertSame('2026-11-10 08:00', $runner->nextRun($schedule, Carbon::parse('2026-11-09 08:00'))->format('Y-m-d H:i'));

        $weekly = new ReportSchedule(['frequency' => 'weekly', 'day_of_week' => 1, 'delivery_time' => '09:00']);
        $this->assertSame('2026-11-16 09:00', $runner->nextRun($weekly, Carbon::parse('2026-11-09 10:00'))->format('Y-m-d H:i'));
        $monthly = new ReportSchedule(['frequency' => 'monthly', 'day_of_month' => 1, 'delivery_time' => '08:00']);
        $this->assertSame('2026-12-01 08:00', $runner->nextRun($monthly, Carbon::parse('2026-11-09 10:00'))->format('Y-m-d H:i'));
        $quarterly = new ReportSchedule(['frequency' => 'quarterly', 'day_of_month' => 1, 'delivery_time' => '08:00']);
        $this->assertSame('2027-01-01 08:00', $runner->nextRun($quarterly, Carbon::parse('2026-11-09 10:00'))->format('Y-m-d H:i'));
    }

    public function test_catering_reminder_skips_campuses_that_already_submitted(): void
    {
        Mail::fake();
        $lkStaff = $this->staffMember('campus-housekeeper', $this->campus('LK'));
        $msaStaff = $this->staffMember('campus-housekeeper', $this->campus('MSA'));
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus('LK')->id, 'reporting_date' => today()]);

        $this->artisan('ksg:catering-reminders')->assertSuccessful();

        $this->assertSame(0, $lkStaff->notifications()->where('type', 'daily_reminder')->count());
        $this->assertSame(1, $msaStaff->notifications()->where('type', 'daily_reminder')->count());
    }

    public function test_missing_submission_emails_campus_staff_with_links_to_submit_for_review(): void
    {
        Notification::fake();
        // Campus requirements start on the day they are seeded: check that day from the next morning.
        $missedDay = today()->toDateString();
        $this->travelTo(today()->addDay()->setTime(9, 0));
        $lkStaff = $this->staffMember('campus-housekeeper', $this->campus('LK'));
        $msaStaff = $this->staffMember('campus-housekeeper', $this->campus('MSA'));
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus('MSA')->id, 'reporting_date' => $missedDay]);

        $this->artisan('ksg:missing-submissions')->assertSuccessful();

        $submitUrl = route('catering.create', ['campus_id' => $this->campus('LK')->id, 'date' => $missedDay]);
        Notification::assertSentTo($lkStaff, SystemNotification::class, function (SystemNotification $notification) use ($lkStaff, $submitUrl) {
            $html = (string) $notification->toMail($lkStaff)->render();

            return $notification->category === 'missing_submission'
                && $notification->via($lkStaff) === ['database', 'mail']
                && in_array($submitUrl, $notification->links, true)
                && str_contains($html, e($submitUrl))
                && str_contains($html, 'for review')
                && str_contains($html, 'Powered by Dex Labs Solutions');
        });
        Notification::assertNotSentTo($msaStaff, SystemNotification::class,
            fn (SystemNotification $n) => str_contains($n->title, 'catering'));
    }

    public function test_super_admin_can_manage_every_module(): void
    {
        $admin = $this->staffMember('super-admin');

        foreach ([
            'dashboard', 'admin.campuses.index', 'admin.campuses.create', 'admin.staff.index', 'admin.role-centres.index', 'admin.roles.create',
            'admin.role-centres.create', 'catering.index', 'housekeeping.index', 'hospitality.index', 'conferences.index', 'submissions.index',
            'reports.index', 'reports.comparison', 'reports.compliance', 'scheduler.index', 'scheduler.create', 'corrections.index',
            'notifications', 'admin.audit.index', 'admin.settings.edit', 'admin.categories.index', 'campuses.overview', 'profile',
        ] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }

        $campus = $this->campus();
        $this->actingAs($admin)->get(route('admin.campuses.edit', $campus))->assertOk();
        $this->actingAs($admin)->get(route('campuses.show', $campus))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.show', $admin))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.edit', $admin))->assertOk();
        $this->actingAs($admin)->get(route('admin.role-centres.edit', RoleCentre::first()))->assertOk();
        $this->actingAs($admin)->get(route('admin.roles.edit', Role::first()))->assertOk();
        $this->actingAs($admin)->get(route('scheduler.edit', ReportSchedule::first()))->assertOk();
    }

    public function test_super_admin_configures_campuses_staff_and_roles_with_audit(): void
    {
        $admin = $this->staffMember('super-admin');
        $staff = $this->staffMember('support-staff');

        $this->actingAs($admin)->post(route('admin.campuses.store'), ['name' => 'Kisumu Campus', 'code' => 'ksm', 'location' => 'Kisumu',
            'requirements' => ['catering' => ['is_required' => 1, 'frequency' => 'weekdays']]])->assertRedirect();
        $kisumu = Campus::firstWhere('code', 'KSM');
        $this->assertSame('weekdays', $kisumu->requirementFor(OperationalModule::Catering)->frequency);

        $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'roles' => [Role::firstWhere('key', 'campus-housekeeper')->id],
            'campuses' => [$kisumu->id], 'primary_campus' => $kisumu->id,
        ])->assertRedirect();
        $this->assertTrue($staff->fresh()->roles->contains('key', 'campus-housekeeper'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_changed', 'auditable_id' => $staff->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campus_assignment_changed', 'auditable_id' => $staff->id]);

        $this->actingAs($admin)->post(route('admin.campuses.toggle', $kisumu))->assertRedirect();
        $this->assertFalse($kisumu->fresh()->is_active);
        $this->assertNotNull($kisumu->fresh()->deactivated_at);

        $this->actingAs($admin)->post(route('admin.staff.toggle', $staff))->assertRedirect();
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_deactivated']);

        $role = Role::firstWhere('key', 'deputy-director-housekeeping');
        $this->actingAs($admin)->put(route('admin.roles.update', $role), ['name' => $role->name, 'role_centre_id' => $role->role_centre_id, 'is_active' => 1,
            'permissions' => Permission::whereIn('key', ['dashboard.management', 'scheduler.manage'])->pluck('id')->all()])->assertRedirect();
        $this->assertTrue($role->fresh()->permissions->contains('key', 'scheduler.manage'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'permission_changed', 'auditable_id' => $role->id]);

        $this->actingAs($admin)->put(route('admin.settings.update'), ['deadline_days_after' => 0, 'deadline_time' => '22:00', 'catering_time' => '18:30', 'max_delivery_attempts' => 4, 'approval_catering' => 1])->assertRedirect();
        $this->assertSame('22:00', Setting::get('records.deadline_time'));
        $this->assertTrue(Setting::get('approval.catering'));
    }
}
