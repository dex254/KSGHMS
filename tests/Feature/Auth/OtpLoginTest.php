<?php

namespace Tests\Feature\Auth;

use App\Mail\LoginOtpMail;
use App\Models\Campus;
use App\Models\LoginOtp;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        Mail::fake();
    }

    private function staff(string ...$roles): User
    {
        return User::factory()->withRoles(...($roles ?: ['support-staff']))->create();
    }

    /** Request a code and return the plain code captured from the email. */
    private function requestCode(User $user): string
    {
        $this->post('/login', ['email' => $user->email])->assertRedirect('/verify-otp');

        $code = null;
        Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use (&$code, $user) {
            $code = $mail->code;

            return $mail->hasTo($user->email);
        });

        return $code;
    }

    public function test_root_and_login_show_the_institutional_login_page(): void
    {
        foreach (['/', '/login'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('Kenya School of Government')
                ->assertSee('Welcome Back')
                ->assertSee('Institutional Email Address')
                ->assertSee('Continue')
                ->assertDontSee('type="password"', false)
                ->assertDontSee('Register');
        }
    }

    public function test_protected_routes_redirect_guests_to_login(): void
    {
        foreach (['/dashboard', '/profile', '/notifications'] as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }
    }

    public function test_email_is_required_and_must_be_valid(): void
    {
        $this->post('/login', ['email' => ''])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
    }

    public function test_unknown_inactive_and_roleless_staff_cannot_request_a_code(): void
    {
        $inactive = User::factory()->inactive()->withRoles('campus-housekeeper')->create();
        $roleless = User::factory()->create();

        foreach (['nobody@ksg.ac.ke', $inactive->email, $roleless->email] as $email) {
            // Same response as a valid address, so registered emails cannot be discovered...
            $this->post('/login', ['email' => $email])->assertRedirect('/verify-otp')->assertSessionHasNoErrors();
            $this->get('/verify-otp')->assertOk();
            // ...but no code exists that could ever sign in.
            $this->post('/verify-otp', ['code' => '123456'])->assertSessionHasErrors('code');
            $this->assertGuest();
            $this->flushSession();
        }

        Mail::assertNothingSent();
        $this->assertDatabaseCount('login_otps', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login_rejected', 'module' => 'authentication']);
    }

    public function test_code_is_emailed_and_only_its_hash_is_stored(): void
    {
        $user = $this->staff();
        $code = $this->requestCode($user);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $otp = LoginOtp::sole();
        $this->assertNotSame($code, $otp->code_hash);
        $this->assertStringNotContainsString($code, json_encode($otp->toArray()));

        $this->get('/verify-otp')->assertOk()->assertDontSee($code);
    }

    public function test_correct_code_signs_in_and_redirects_to_resolved_role_centre(): void
    {
        $user = $this->staff('campus-housekeeper');
        $user->campuses()->attach(Campus::firstWhere('code', 'MSA'), ['is_primary' => true]);
        $code = $this->requestCode($user);

        $this->post('/verify-otp', ['code' => $code])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->get('/dashboard')->assertOk()->assertSee('Campus Housekeeper')->assertSee('Mombasa Campus')->assertSee('Catering');
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $user->id]);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertNotNull(LoginOtp::sole()->consumed_at);
    }

    public function test_highest_priority_role_centre_wins_for_multi_role_staff(): void
    {
        $user = $this->staff('support-staff', 'head-of-housekeeping');
        $this->post('/verify-otp', ['code' => $this->requestCode($user)]);

        $this->get('/dashboard')->assertOk()->assertSee('Head of Housekeeping')->assertSee('Management Dashboard');
    }

    public function test_a_code_cannot_be_reused(): void
    {
        $user = $this->staff();
        $code = $this->requestCode($user);
        $this->post('/verify-otp', ['code' => $code]);
        $this->post('/logout');

        $this->post('/verify-otp', ['code' => $code])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_codes_are_rejected_and_lock_after_max_attempts(): void
    {
        $user = $this->staff();
        $code = $this->requestCode($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        $max = config('ksg.otp.max_attempts');
        for ($i = 1; $i < $max; $i++) {
            $this->post('/verify-otp', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/verify-otp', ['code' => $wrong])->assertRedirect('/login');

        // Even the right code no longer works once locked.
        $this->post('/verify-otp', ['code' => $code])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = $this->staff();
        $code = $this->requestCode($user);

        $this->travel(config('ksg.otp.ttl') + 1)->minutes();

        $this->post('/verify-otp', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_resend_respects_cooldown_and_replaces_the_code(): void
    {
        $user = $this->staff();
        $first = $this->requestCode($user);

        $this->from('/verify-otp')->post('/verify-otp/resend')->assertSessionHasErrors('code');

        $this->travel(config('ksg.otp.resend_cooldown') + 1)->seconds();
        $this->from('/verify-otp')->post('/verify-otp/resend')->assertSessionHas('status');
        Mail::assertSentCount(2);

        $second = Mail::sent(LoginOtpMail::class)->last()->code;
        if ($first !== $second) {
            $this->post('/verify-otp', ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post('/verify-otp', ['code' => $second])->assertRedirect('/dashboard');
    }

    public function test_verify_page_requires_an_open_login_attempt(): void
    {
        $this->get('/verify-otp')->assertRedirect('/login');
    }

    public function test_code_is_bound_to_the_browser_session_that_requested_it(): void
    {
        $user = $this->staff();
        $code = $this->requestCode($user);

        // A different session (no challenge id) cannot use the code.
        $this->flushSession();
        $this->post('/verify-otp', ['code' => $code])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_authenticated_users_are_redirected_from_login_to_dashboard(): void
    {
        $user = $this->staff();
        $this->actingAs($user);

        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/login')->assertRedirect('/dashboard');
        $this->get('/profile')->assertOk()->assertSee($user->email);
        $this->get('/notifications')->assertOk();
    }

    public function test_deactivated_staff_are_signed_out_on_next_request(): void
    {
        $user = $this->staff();
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_email_lookup_is_case_insensitive(): void
    {
        $user = $this->staff();
        $this->post('/login', ['email' => strtoupper($user->email)])->assertRedirect('/verify-otp');
    }
}
