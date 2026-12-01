<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        $this->admin = User::factory()->withRoles('super-admin')->create();
    }

    private function roleId(string $key): int
    {
        return Role::where('key', $key)->value('id');
    }

    /** A non-super-admin who has been granted staff.manage individually. */
    private function staffManager(): User
    {
        $manager = User::factory()->withRoles('head-of-housekeeping')->create();
        $manager->directPermissions()->attach(Permission::where('key', 'staff.manage')->value('id'));

        return $manager;
    }

    public function test_admin_adds_a_staff_member_with_roles_and_campuses(): void
    {
        $campus = Campus::where('code', 'LK')->firstOrFail();

        $this->actingAs($this->admin)->get(route('admin.staff.create'))->assertOk()->assertSee('Add staff member');

        $response = $this->actingAs($this->admin)->post(route('admin.staff.store'), [
            'name' => 'Jane Wanjiru',
            'staff_number' => 'KSG90001',
            'email' => 'Jane.Wanjiru@KSG.ac.ke',
            'department' => 'Housekeeping',
            'roles' => [$this->roleId('campus-housekeeper')],
            'campuses' => [$campus->id],
        ]);

        $staff = User::firstWhere('email', 'jane.wanjiru@ksg.ac.ke');
        $response->assertRedirect(route('admin.staff.show', $staff));
        $this->assertTrue($staff->is_active);
        $this->assertSame(['campus-housekeeper'], $staff->roles->pluck('key')->all());
        $this->assertTrue((bool) $staff->campuses()->first()->pivot->is_primary);
        $this->assertTrue($staff->isAuthorisedForAccess());
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_created', 'auditable_id' => $staff->id]);
    }

    public function test_adding_staff_rejects_a_duplicate_email(): void
    {
        $existing = User::factory()->create();

        $this->actingAs($this->admin)->post(route('admin.staff.store'), ['name' => 'Someone', 'email' => $existing->email])
            ->assertSessionHasErrors('email');
    }

    public function test_staff_without_staff_manage_cannot_add_or_change_staff(): void
    {
        $housekeeper = User::factory()->withRoles('campus-housekeeper')->create();
        $other = User::factory()->withRoles('support-staff')->create();

        $this->actingAs($housekeeper)->post(route('admin.staff.store'), ['name' => 'X', 'email' => 'x@ksg.ac.ke'])->assertForbidden();
        $this->actingAs($housekeeper)->patch(route('admin.staff.roles.update', $other), ['roles' => [$this->roleId('super-admin')]])->assertForbidden();
        $this->actingAs($housekeeper)->post(route('admin.staff.toggle', $other))->assertForbidden();
    }

    public function test_admin_updates_staff_details_including_name_and_staff_number(): void
    {
        $staff = User::factory()->withRoles('support-staff')->create();

        $this->actingAs($this->admin)->put(route('admin.staff.update', $staff), [
            'name' => 'Corrected Name',
            'staff_number' => 'KSG12345',
            'email' => $staff->email,
            'roles' => [$this->roleId('support-staff')],
        ])->assertRedirect(route('admin.staff.show', $staff));

        $staff->refresh();
        $this->assertSame('Corrected Name', $staff->name);
        $this->assertSame('KSG12345', $staff->staff_number);
        $this->assertSame('Corrected Name', AuditLog::where('action', 'staff_updated')->latest('id')->first()->new_values['name']);
    }

    public function test_roles_are_changed_from_the_table(): void
    {
        $staff = User::factory()->withRoles('support-staff')->create();

        $this->actingAs($this->admin)->get(route('admin.staff.index'))->assertOk()->assertSee(route('admin.staff.roles.update', $staff));

        $this->actingAs($this->admin)->from(route('admin.staff.index'))
            ->patch(route('admin.staff.roles.update', $staff), ['roles' => [$this->roleId('campus-housekeeper')]])
            ->assertRedirect(route('admin.staff.index'))
            ->assertSessionHas('status');

        $this->assertSame(['campus-housekeeper'], $staff->roles()->pluck('key')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_changed', 'auditable_id' => $staff->id]);
    }

    public function test_table_role_change_keeps_retired_roles(): void
    {
        Role::create(['key' => 'legacy-role', 'name' => 'Legacy', 'is_active' => false]);
        $staff = User::factory()->withRoles('support-staff', 'legacy-role')->create();

        $this->actingAs($this->admin)->patch(route('admin.staff.roles.update', $staff), ['roles' => [$this->roleId('campus-housekeeper')]]);

        $this->assertEqualsCanonicalizing(['campus-housekeeper', 'legacy-role'], $staff->roles()->pluck('key')->all());
    }

    public function test_only_super_admins_can_grant_the_super_admin_role(): void
    {
        $manager = $this->staffManager();
        $staff = User::factory()->withRoles('support-staff')->create();

        $this->actingAs($manager)->patch(route('admin.staff.roles.update', $staff), ['roles' => [$this->roleId('super-admin')]])
            ->assertSessionHasErrors('status');
        $this->actingAs($manager)->post(route('admin.staff.store'), [
            'name' => 'Escalated', 'email' => 'escalated@ksg.ac.ke', 'roles' => [$this->roleId('super-admin')],
        ])->assertSessionHasErrors('roles');

        $this->assertFalse($staff->roles()->where('key', 'super-admin')->exists());
        $this->assertDatabaseMissing('users', ['email' => 'escalated@ksg.ac.ke']);
    }

    public function test_non_super_admin_cannot_remove_the_super_admin_role(): void
    {
        $manager = $this->staffManager();
        $otherAdmin = User::factory()->withRoles('super-admin')->create();

        $this->actingAs($manager)->patch(route('admin.staff.roles.update', $otherAdmin), ['roles' => [$this->roleId('support-staff')]])
            ->assertSessionHasErrors('status');

        $this->assertTrue($otherAdmin->roles()->where('key', 'super-admin')->exists());
    }

    public function test_admin_cannot_remove_their_own_super_admin_role_from_the_table(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.staff.roles.update', $this->admin), ['roles' => [$this->roleId('support-staff')]])
            ->assertSessionHasErrors('status');

        $this->assertTrue($this->admin->roles()->where('key', 'super-admin')->exists());
    }

    public function test_staff_are_deactivated_and_reactivated_from_the_table(): void
    {
        $staff = User::factory()->withRoles('support-staff')->create();

        $this->actingAs($this->admin)->get(route('admin.staff.index'))->assertSee(route('admin.staff.toggle', $staff));

        $this->actingAs($this->admin)->post(route('admin.staff.toggle', $staff));
        $this->assertFalse($staff->refresh()->is_active);
        $this->assertFalse($staff->isAuthorisedForAccess());

        $this->actingAs($this->admin)->post(route('admin.staff.toggle', $staff));
        $this->assertTrue($staff->refresh()->is_active);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $this->actingAs($this->admin)->post(route('admin.staff.toggle', $this->admin))->assertSessionHasErrors('status');

        $this->assertTrue($this->admin->refresh()->is_active);
    }
}
