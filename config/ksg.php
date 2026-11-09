<?php

return [
    'institution' => 'Kenya School of Government',
    'system_name' => 'Integrated Catering, Housekeeping, Hospitality and Conference Management System',
    'system_short_name' => env('KSG_SYSTEM_SHORT_NAME', 'KSG ICHHCMS'),

    // Path under public/. Drop the official logo here; a monogram is shown until it exists.
    'logo' => env('KSG_LOGO_PATH', 'images/ksg-logo.png'),

    'support_email' => env('KSG_SUPPORT_EMAIL', 'ict@ksg.ac.ke'),

    'otp' => [
        'length' => 6,
        // Minutes a code stays valid.
        'ttl' => (int) env('KSG_OTP_TTL', 5),
        // Wrong guesses allowed per code before the login attempt is locked.
        'max_attempts' => (int) env('KSG_OTP_MAX_ATTEMPTS', 5),
        // Seconds the user must wait between resends.
        'resend_cooldown' => (int) env('KSG_OTP_RESEND_COOLDOWN', 60),
        // Resends allowed per login attempt.
        'max_resends' => (int) env('KSG_OTP_MAX_RESENDS', 3),
        // Codes that may be emailed to one address per hour (sends + resends).
        'max_sends_per_hour' => (int) env('KSG_OTP_MAX_SENDS_PER_HOUR', 8),
    ],

    /*
    | Every permission the application checks. Roles are given permissions
    | through the Role Centres & Permissions screen; staff can also receive
    | individual grants on their staff record.
    */
    'permissions' => [
        'Management' => [
            'dashboard.management' => 'View the institution-wide management dashboard',
            'campuses.view-all' => 'Access operational data for all campuses',
        ],
        'Administration' => [
            'campuses.manage' => 'Register and configure campuses',
            'staff.manage' => 'Manage staff accounts, campuses and access',
            'roles.manage' => 'Configure Role Centres, roles and permissions',
            'settings.manage' => 'Configure system settings and categories',
            'audit.view' => 'View the system audit log',
        ],
        'Operational entry' => [
            'catering.enter' => 'Enter catering records',
            'housekeeping.enter' => 'Enter housekeeping records',
            'hospitality.enter' => 'Enter hospitality records',
            'hospitality.costs' => 'Record hospitality operational costs',
            'conference.enter' => 'Register conferences',
            'records.enter-on-behalf' => 'Enter records on behalf of another staff member',
            'submissions.view' => 'View all submissions for assigned campuses',
        ],
        'Review and corrections' => [
            'records.review' => 'Review submitted records',
            'records.approve' => 'Approve or reject submitted records',
            'corrections.request' => 'Request corrections to locked records',
            'corrections.approve' => 'Approve or reject correction requests',
        ],
        'Reporting' => [
            'reports.view' => 'Generate campus reports',
            'reports.consolidated' => 'Generate consolidated, comparison and compliance reports',
            'reports.export' => 'Download reports as Excel, PDF or CSV',
            'scheduler.view' => 'View scheduled reports',
            'scheduler.manage' => 'Configure scheduled reports',
        ],
    ],

    /*
    | Module registry. A Role Centre lists the module keys it offers; a module
    | is shown only when the user holds at least one of its permissions
    | (an empty list means every signed-in user).
    */
    'modules' => [
        'dashboard' => ['label' => 'Dashboard', 'route' => 'dashboard', 'group' => null, 'permissions' => []],
        'campuses' => ['label' => 'Campus Management', 'route' => 'admin.campuses.index', 'group' => 'Campuses', 'permissions' => ['campuses.manage']],
        'campus-overview' => ['label' => 'All Campuses', 'route' => 'campuses.overview', 'group' => 'Campuses', 'permissions' => ['campuses.view-all']],
        'my-campus' => ['label' => 'My Campus', 'route' => 'campuses.mine', 'group' => 'Campuses', 'permissions' => []],
        'catering' => ['label' => 'Catering', 'route' => 'catering.index', 'group' => 'Operations', 'permissions' => ['catering.enter', 'campuses.view-all']],
        'housekeeping' => ['label' => 'Housekeeping', 'route' => 'housekeeping.index', 'group' => 'Operations', 'permissions' => ['housekeeping.enter', 'campuses.view-all']],
        'hospitality' => ['label' => 'Hospitality', 'route' => 'hospitality.index', 'group' => 'Operations', 'permissions' => ['hospitality.enter', 'campuses.view-all']],
        'conferences' => ['label' => 'Conferences', 'route' => 'conferences.index', 'group' => 'Operations', 'permissions' => ['conference.enter', 'campuses.view-all']],
        'submissions' => ['label' => 'Daily Submissions', 'route' => 'submissions.index', 'group' => 'Operations', 'permissions' => []],
        'drafts' => ['label' => 'My Drafts', 'route' => 'submissions.drafts', 'group' => 'Operations', 'permissions' => ['catering.enter', 'housekeeping.enter', 'hospitality.enter', 'conference.enter']],
        'history' => ['label' => 'Submission History', 'route' => 'submissions.history', 'group' => 'Operations', 'permissions' => ['catering.enter', 'housekeeping.enter', 'hospitality.enter', 'conference.enter']],
        'reports' => ['label' => 'Reports', 'route' => 'reports.index', 'group' => 'Reports', 'permissions' => ['reports.view', 'reports.consolidated']],
        'comparison' => ['label' => 'Campus Comparison', 'route' => 'reports.comparison', 'group' => 'Reports', 'permissions' => ['reports.consolidated']],
        'compliance' => ['label' => 'Reporting Compliance', 'route' => 'reports.compliance', 'group' => 'Reports', 'permissions' => ['reports.consolidated']],
        'scheduler' => ['label' => 'Report Scheduler', 'route' => 'scheduler.index', 'group' => 'Reports', 'permissions' => ['scheduler.view', 'scheduler.manage']],
        'corrections' => ['label' => 'Corrections', 'route' => 'corrections.index', 'group' => 'Approvals', 'permissions' => ['corrections.request', 'corrections.approve']],
        'staff' => ['label' => 'Staff Management', 'route' => 'admin.staff.index', 'group' => 'Administration', 'permissions' => ['staff.manage']],
        'role-centres' => ['label' => 'Role Centres & Permissions', 'route' => 'admin.role-centres.index', 'group' => 'Administration', 'permissions' => ['roles.manage']],
        'audit' => ['label' => 'Audit Logs', 'route' => 'admin.audit.index', 'group' => 'Administration', 'permissions' => ['audit.view']],
        'settings' => ['label' => 'System Settings', 'route' => 'admin.settings.edit', 'group' => 'Administration', 'permissions' => ['settings.manage']],
        'notifications' => ['label' => 'Notifications', 'route' => 'notifications', 'group' => null, 'permissions' => [], 'hidden_in_nav' => true],
    ],

    /*
    | Defaults for configurable settings (overridden in System Settings).
    */
    'settings' => [
        // A record for date D locks at (D + deadline_days_after) at deadline_time.
        'records.deadline_days_after' => 1,
        'records.deadline_time' => '08:00',
        'approval.catering' => false,
        'approval.housekeeping' => false,
        'approval.hospitality' => false,
        'approval.conference' => false,
        'reminders.catering_time' => '19:00',
        'reminders.escalate_missing' => true,
        'reports.daily_time' => '08:00',
        'reports.max_delivery_attempts' => 3,
    ],
];
