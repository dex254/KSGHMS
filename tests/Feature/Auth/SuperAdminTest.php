<?php

namespace Tests\Feature\Auth;

use App\Mail\LoginOtpMail;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_super_admin_signs_in_to_system_administration_with_all_permissions(): void
    {
        Mail::fake();
        $admin = User::factory()->withRoles('super-admin', 'support-staff')->create();

        $this->post('/login', ['email' => $admin->email])->assertRedirect('/verify-otp');
        $code = Mail::sent(LoginOtpMail::class)->first()->code;
        $this->post('/verify-otp', ['code' => $code])->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Super Administrator')
            ->assertSee('Management Dashboard')
            ->assertSee('Staff Management')
            ->assertSee('Role Centres &amp; Permissions', false);

        $this->assertTrue($admin->can('catering.enter'));
        $this->assertTrue($admin->can('any.future.permission'));
    }

    public function test_regular_staff_do_not_get_unassigned_permissions(): void
    {
        $user = User::factory()->withRoles('campus-housekeeper')->create();

        $this->assertTrue($user->can('catering.enter'));
        $this->assertFalse($user->can('staff.manage'));
    }
}
