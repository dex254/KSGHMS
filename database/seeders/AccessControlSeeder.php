<?php

namespace Database\Seeders;

use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\OperationalCategory;
use App\Models\Permission;
use App\Models\ReportSchedule;
use App\Models\Role;
use App\Models\RoleCentre;
use App\Services\Reporting\ReportScheduleRunner;
use Illuminate\Database\Seeder;

/**
 * Baseline campuses, Role Centres, roles, permissions, categories and the
 * default 08:00 report schedule. Safe to re-run: existing configuration
 * changed through the UI is not overwritten except for the built-in roles'
 * Role Centre links.
 */
class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $this->campuses();
        $this->permissions();
        $this->roleCentres();
        $this->categories();
        $this->defaultSchedule();
    }

    private function campuses(): void
    {
        foreach ([
            'LK' => ['Lower Kabete Campus', 'Lower Kabete, Nairobi'],
            'HQ' => ['Headquarters', 'Lower Kabete Road, Nairobi'],
            'BAR' => ['Baringo Campus', 'Kabarnet, Baringo'],
            'MSA' => ['Mombasa Campus', 'Mombasa'],
            'MTG' => ['Matuga Campus', 'Matuga, Kwale'],
            'EMB' => ['Embu Campus', 'Embu'],
        ] as $code => [$name, $location]) {
            $campus = Campus::firstOrCreate(['code' => $code], ['name' => $name, 'location' => $location, 'is_active' => true]);
            $campus->location ??= $location;
            $campus->save();
            $campus->ensureReportingRequirements();
        }
    }

    private function permissions(): void
    {
        foreach (config('ksg.permissions') as $group => $permissions) {
            foreach ($permissions as $key => $name) {
                Permission::updateOrCreate(['key' => $key], ['name' => $name, 'group' => $group]);
            }
        }
    }

    private function roleCentres(): void
    {
        $all = array_keys(config('ksg.modules'));
        $management = ['dashboard', 'campus-overview', 'catering', 'housekeeping', 'hospitality', 'conferences', 'submissions',
            'reports', 'comparison', 'compliance', 'corrections', 'scheduler', 'pricing', 'notifications'];
        $managementPermissions = ['dashboard.management', 'campuses.view-all', 'submissions.view', 'records.review', 'records.approve',
            'corrections.approve', 'reports.view', 'reports.consolidated', 'reports.export', 'scheduler.view', 'pricing.view'];

        $centres = [
            'super-administrator' => [
                'name' => 'Super Administrator',
                'description' => 'Complete system-wide configuration and oversight.',
                'priority' => 10,
                'modules' => $all,
                'roles' => ['super-admin' => ['Super Administrator', collect(config('ksg.permissions'))->flatMap(fn ($p) => array_keys($p))->all()]],
            ],
            'head-of-housekeeping' => [
                'name' => 'Head of Housekeeping',
                'description' => 'Institutional management oversight across all campuses.',
                'priority' => 20,
                'modules' => $management,
                'roles' => ['head-of-housekeeping' => ['Head of Housekeeping', [...$managementPermissions, 'scheduler.manage', 'pricing.manage', 'pricing.approve']]],
            ],
            'deputy-director-housekeeping' => [
                'name' => 'Deputy Director of Housekeeping',
                'description' => 'Management and supervisory access across campuses.',
                'priority' => 30,
                'modules' => $management,
                'roles' => ['deputy-director-housekeeping' => ['Deputy Director of Housekeeping', $managementPermissions]],
            ],
            'campus-housekeeper' => [
                'name' => 'Campus Housekeeper',
                'description' => 'Campus operational data entry, submissions and campus reports.',
                'priority' => 40,
                'modules' => ['dashboard', 'my-campus', 'housekeeping', 'catering', 'hospitality', 'conferences', 'submissions', 'drafts',
                    'history', 'reports', 'corrections', 'notifications'],
                'roles' => ['campus-housekeeper' => ['Campus Housekeeper', ['housekeeping.enter', 'catering.enter', 'hospitality.enter',
                    'conference.enter', 'records.enter-on-behalf', 'submissions.view', 'corrections.request', 'reports.view', 'reports.export']]],
            ],
            'support-staff' => [
                'name' => 'Support Staff',
                'description' => 'Simplified daily data entry for the modules assigned to you.',
                'priority' => 50,
                // Module entry permissions are granted per staff member on their staff record.
                'modules' => ['dashboard', 'catering', 'housekeeping', 'hospitality', 'conferences', 'drafts', 'submissions', 'history', 'notifications'],
                'roles' => ['support-staff' => ['Support Staff', []]],
            ],
        ];

        foreach ($centres as $key => $centre) {
            $roleCentre = RoleCentre::firstOrCreate(['key' => $key], [
                'name' => $centre['name'],
                'description' => $centre['description'],
                'priority' => $centre['priority'],
                'modules' => $centre['modules'],
                'is_active' => true,
            ]);

            foreach ($centre['roles'] as $roleKey => [$roleName, $rolePermissions]) {
                $role = Role::firstWhere('key', $roleKey);
                $isNew = ! $role;
                $role ??= new Role(['key' => $roleKey]);
                $role->fill(['name' => $roleName, 'role_centre_id' => $roleCentre->id, 'is_active' => true])->save();

                // Seed permissions for new roles; super-admin always holds everything.
                if ($isNew || $roleKey === 'super-admin') {
                    $role->permissions()->syncWithoutDetaching(Permission::whereIn('key', $rolePermissions)->pluck('id'));
                }
            }
        }

        // Retire Role Centres and roles from the earlier prototype (kept for history).
        RoleCentre::whereNotIn('key', array_keys($centres))->update(['is_active' => false]);
        Role::whereNotIn('key', collect($centres)->flatMap(fn ($c) => array_keys($c['roles'])))->update(['is_active' => false]);
    }

    private function categories(): void
    {
        $categories = [
            OperationalModule::Catering->value => ['Programme participants', 'Visiting guests', 'Contractors and service providers', 'Other participants'],
            // Room types of the KSG consolidated charge sheet; campuses price the ones they have.
            OperationalModule::Housekeeping->value => ['Standard rooms', 'Deluxe rooms', 'Executive rooms', 'Ultra-Modern superior rooms',
                'Ultra-Modern elegant rooms', 'Ultra-Modern executive rooms', 'Ultra-Modern suites', 'Guest house rooms', 'Cottages'],
            OperationalModule::Hospitality->value => ['VIP reception', 'Event hosting', 'Guest services', 'Refreshment service', 'Other hospitality service'],
            OperationalModule::Conference->value => ['Training programme', 'Workshop', 'Seminar', 'Conference', 'Meeting', 'Retreat'],
        ];

        foreach ($categories as $module => $names) {
            foreach ($names as $order => $name) {
                OperationalCategory::firstOrCreate(['module' => $module, 'name' => $name], ['sort_order' => $order, 'is_active' => true]);
            }
        }
    }

    private function defaultSchedule(): void
    {
        if (ReportSchedule::where('name', 'Daily campus and consolidated reports')->exists()) {
            return;
        }

        $schedule = new ReportSchedule([
            'name' => 'Daily campus and consolidated reports',
            'report_type' => 'comprehensive',
            'period' => 'previous_day',
            'frequency' => 'daily',
            'delivery_time' => '08:00',
            'campus_ids' => null,
            'individual_reports' => true,
            'consolidated_report' => true,
            'formats' => ['xlsx', 'pdf'],
            'recipients' => ['roles' => ['super-admin', 'head-of-housekeeping', 'deputy-director-housekeeping'], 'users' => [], 'emails' => []],
            'template' => 'standard',
            'is_active' => true,
        ]);
        $schedule->next_run_at = app(ReportScheduleRunner::class)->nextRun($schedule, now());
        $schedule->save();
    }
}
