<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CampusController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\RoleCentreController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OtpController;
use App\Http\Controllers\CampusOverviewController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Operations\CateringController;
use App\Http\Controllers\Operations\ConferenceController;
use App\Http\Controllers\Operations\HospitalityController;
use App\Http\Controllers\Operations\HousekeepingController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportScheduleController;
use App\Http\Controllers\SubmissionController;
use App\Http\Middleware\EnsureAuthorisedStaff;
use App\Http\Middleware\RequirePermission;
use Illuminate\Support\Facades\Route;

/*
| One login interface, one authentication process, one shared application.
| Nothing outside the guest group is reachable without a verified OTP sign-in.
| Every module route is guarded on the backend by permission middleware and
| policies, independent of what the navigation shows.
*/

Route::middleware('guest')->group(function () {
    Route::get('/', [LoginController::class, 'show'])->name('home');
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/verify-otp', [OtpController::class, 'show'])->name('otp.show');
    Route::post('/verify-otp', [OtpController::class, 'verify'])->name('otp.verify');
    Route::post('/verify-otp/resend', [OtpController::class, 'resend'])->name('otp.resend');
});

Route::middleware(['auth', EnsureAuthorisedStaff::class])->group(function () {
    $permission = fn (string ...$keys) => RequirePermission::class.':'.implode('|', $keys);

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/profile', ProfileController::class)->name('profile');

    // Notification Centre
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // Campuses (viewing)
    Route::get('/campuses', [CampusOverviewController::class, 'overview'])->middleware($permission('campuses.view-all'))->name('campuses.overview');
    Route::get('/my-campus', [CampusOverviewController::class, 'mine'])->name('campuses.mine');
    Route::get('/campuses/{campus}', [CampusOverviewController::class, 'show'])->name('campuses.show');

    // Operational modules
    foreach ([
        'catering' => [CateringController::class, 'catering', 'catering.enter'],
        'housekeeping' => [HousekeepingController::class, 'housekeeping', 'housekeeping.enter'],
        'hospitality' => [HospitalityController::class, 'hospitality', 'hospitality.enter'],
        'conferences' => [ConferenceController::class, 'conferences', 'conference.enter'],
    ] as $prefix => [$controller, $name, $entry]) {
        Route::prefix($prefix)->name($name.'.')->middleware($permission($entry, 'campuses.view-all'))->group(function () use ($controller) {
            Route::get('/', [$controller, 'index'])->name('index');
            Route::get('/create', [$controller, 'create'])->name('create');
            Route::post('/', [$controller, 'store'])->name('store');
            Route::get('/{record}', [$controller, 'show'])->whereNumber('record')->name('show');
            Route::get('/{record}/edit', [$controller, 'edit'])->whereNumber('record')->name('edit');
            Route::put('/{record}', [$controller, 'update'])->whereNumber('record')->name('update');
            Route::delete('/{record}', [$controller, 'destroy'])->whereNumber('record')->name('destroy');
            Route::post('/{record}/review', [$controller, 'review'])->whereNumber('record')->name('review');
            Route::post('/{record}/approve', [$controller, 'approve'])->whereNumber('record')->name('approve');
            Route::post('/{record}/reject', [$controller, 'reject'])->whereNumber('record')->name('reject');
        });
    }
    Route::patch('/conferences/{record}/status', [ConferenceController::class, 'updateStatus'])->whereNumber('record')->name('conferences.status');
    Route::get('/conferences/{record}/documents/{attachment}', [ConferenceController::class, 'attachment'])->whereNumber('record')->name('conferences.attachment');

    // Daily Submissions
    Route::get('/submissions', [SubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/submissions/drafts', [SubmissionController::class, 'drafts'])->name('submissions.drafts');
    Route::get('/submissions/history', [SubmissionController::class, 'history'])->name('submissions.history');

    // Corrections
    Route::middleware($permission('corrections.request', 'corrections.approve', 'submissions.view'))->group(function () {
        Route::get('/corrections', [CorrectionController::class, 'index'])->name('corrections.index');
        Route::get('/corrections/new/{module}/{record}', [CorrectionController::class, 'create'])->whereNumber('record')->name('corrections.create');
        Route::post('/corrections/new/{module}/{record}', [CorrectionController::class, 'store'])->whereNumber('record')->name('corrections.store');
        Route::get('/corrections/{correction}', [CorrectionController::class, 'show'])->name('corrections.show');
        Route::post('/corrections/{correction}/approve', [CorrectionController::class, 'approve'])->name('corrections.approve');
        Route::post('/corrections/{correction}/reject', [CorrectionController::class, 'reject'])->name('corrections.reject');
        Route::get('/corrections/{correction}/amend', [CorrectionController::class, 'amend'])->name('corrections.amend');
        Route::post('/corrections/{correction}/amend', [CorrectionController::class, 'applyAmendment'])->name('corrections.apply');
    });

    // Reporting
    Route::middleware($permission('reports.view', 'reports.consolidated'))->prefix('reports')->name('reports.')->group(function () use ($permission) {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/view', [ReportController::class, 'show'])->name('show');
        Route::get('/export/{format}', [ReportController::class, 'export'])->name('export');
        Route::get('/comparison', [ReportController::class, 'comparison'])->middleware($permission('reports.consolidated'))->name('comparison');
        Route::get('/compliance', [ReportController::class, 'compliance'])->middleware($permission('reports.consolidated'))->name('compliance');
    });

    // Pricing Settings: campus price lists (authorised further by PricingConfigurationPolicy)
    Route::middleware($permission('pricing.view', 'pricing.manage', 'pricing.approve'))->prefix('pricing')->name('pricing.')->group(function () {
        Route::get('/', [PricingController::class, 'index'])->name('index');
        Route::get('/history', [PricingController::class, 'history'])->name('history');
        Route::get('/charge-sheet', [PricingController::class, 'chargeSheet'])->name('charge-sheet');
        Route::get('/rates', [PricingController::class, 'rates'])->name('rates');
        Route::get('/campuses/{campus}', [PricingController::class, 'campus'])->name('campus');
        Route::get('/create', [PricingController::class, 'create'])->name('create');
        Route::post('/', [PricingController::class, 'store'])->name('store');
        Route::get('/{pricing}', [PricingController::class, 'show'])->whereNumber('pricing')->name('show');
        Route::get('/{pricing}/edit', [PricingController::class, 'edit'])->whereNumber('pricing')->name('edit');
        Route::put('/{pricing}', [PricingController::class, 'update'])->whereNumber('pricing')->name('update');
        Route::delete('/{pricing}', [PricingController::class, 'destroy'])->whereNumber('pricing')->name('destroy');
        Route::post('/{pricing}/submit', [PricingController::class, 'submit'])->whereNumber('pricing')->name('submit');
        Route::post('/{pricing}/approve', [PricingController::class, 'approve'])->whereNumber('pricing')->name('approve');
        Route::post('/{pricing}/reject', [PricingController::class, 'reject'])->whereNumber('pricing')->name('reject');
        Route::post('/{pricing}/activate', [PricingController::class, 'activate'])->whereNumber('pricing')->name('activate');
    });

    // Report scheduler (batch pages and downloads are also open to recipients)
    Route::get('/scheduler/batches/{batch}', [ReportScheduleController::class, 'batch'])->name('scheduler.batch');
    Route::get('/scheduler/reports/{report}/download', [ReportScheduleController::class, 'download'])->name('scheduler.download');
    Route::middleware($permission('scheduler.view', 'scheduler.manage'))->group(function () use ($permission) {
        Route::get('/scheduler', [ReportScheduleController::class, 'index'])->name('scheduler.index');
        Route::middleware($permission('scheduler.manage'))->group(function () {
            Route::get('/scheduler/create', [ReportScheduleController::class, 'create'])->name('scheduler.create');
            Route::post('/scheduler', [ReportScheduleController::class, 'store'])->name('scheduler.store');
            Route::get('/scheduler/{schedule}/edit', [ReportScheduleController::class, 'edit'])->name('scheduler.edit');
            Route::put('/scheduler/{schedule}', [ReportScheduleController::class, 'update'])->name('scheduler.update');
            Route::post('/scheduler/{schedule}/run', [ReportScheduleController::class, 'run'])->name('scheduler.run');
        });
    });

    // Administration
    Route::prefix('admin')->name('admin.')->group(function () use ($permission) {
        Route::middleware($permission('campuses.manage'))->group(function () {
            Route::get('/campuses', [CampusController::class, 'index'])->name('campuses.index');
            Route::get('/campuses/create', [CampusController::class, 'create'])->name('campuses.create');
            Route::post('/campuses', [CampusController::class, 'store'])->name('campuses.store');
            Route::get('/campuses/{campus}/edit', [CampusController::class, 'edit'])->name('campuses.edit');
            Route::put('/campuses/{campus}', [CampusController::class, 'update'])->name('campuses.update');
            Route::post('/campuses/{campus}/toggle', [CampusController::class, 'toggle'])->name('campuses.toggle');
            Route::post('/campuses/{campus}/staff', [CampusController::class, 'assignStaff'])->name('campuses.staff.assign');
            Route::delete('/campuses/{campus}/staff/{user}', [CampusController::class, 'removeStaff'])->name('campuses.staff.remove');
        });

        Route::middleware($permission('staff.manage'))->group(function () {
            Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
            Route::get('/staff/create', [StaffController::class, 'create'])->name('staff.create');
            Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
            Route::get('/staff/{staff}', [StaffController::class, 'show'])->name('staff.show');
            Route::get('/staff/{staff}/edit', [StaffController::class, 'edit'])->name('staff.edit');
            Route::put('/staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
            Route::patch('/staff/{staff}/roles', [StaffController::class, 'updateRoles'])->name('staff.roles.update');
            Route::post('/staff/{staff}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');
        });

        Route::middleware($permission('roles.manage'))->group(function () {
            Route::get('/role-centres', [RoleCentreController::class, 'index'])->name('role-centres.index');
            Route::get('/role-centres/create', [RoleCentreController::class, 'create'])->name('role-centres.create');
            Route::post('/role-centres', [RoleCentreController::class, 'store'])->name('role-centres.store');
            Route::get('/role-centres/{roleCentre}/edit', [RoleCentreController::class, 'edit'])->name('role-centres.edit');
            Route::put('/role-centres/{roleCentre}', [RoleCentreController::class, 'update'])->name('role-centres.update');
            Route::get('/roles/create', [RoleCentreController::class, 'createRole'])->name('roles.create');
            Route::post('/roles', [RoleCentreController::class, 'storeRole'])->name('roles.store');
            Route::get('/roles/{role}/edit', [RoleCentreController::class, 'editRole'])->name('roles.edit');
            Route::put('/roles/{role}', [RoleCentreController::class, 'updateRole'])->name('roles.update');
        });

        Route::middleware($permission('settings.manage'))->group(function () {
            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        });

        Route::middleware($permission('audit.view'))->group(function () {
            Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');
            Route::get('/audit/{log}', [AuditLogController::class, 'show'])->name('audit.show');
        });
    });
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
