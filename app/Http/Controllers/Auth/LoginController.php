<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class LoginController extends Controller
{
    public const CHALLENGE_SESSION_KEY = 'login.challenge';

    public function __construct(private OtpService $otp, private AuditLogger $audit) {}

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Please enter your institutional email address.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $this->throttle('login-ip:'.$request->ip(), 10, 60);
        $this->throttle('otp-send:'.$email, config('ksg.otp.max_sends_per_hour'), 3600);

        $user = User::query()->where('email', $email)->first();

        // Unknown, inactive and unauthorised addresses get exactly the same
        // response as valid ones, so the form cannot be used to discover
        // which emails are registered. No code is generated or sent.
        if (! $user || ! $user->isAuthorisedForAccess()) {
            $this->audit->log('login_rejected', 'authentication', $user, 'Sign-in requested for an unregistered, inactive or unauthorised email',
                context: ['email' => $email, 'reason' => ! $user ? 'not_registered' : (! $user->is_active ? 'inactive' : 'no_role')], user: $user);
            $request->session()->put(self::CHALLENGE_SESSION_KEY, ['decoy' => $email, 'sent_at' => now()->timestamp, 'attempts' => 0, 'resends' => 0]);

            return redirect()->route('otp.show');
        }

        try {
            $otp = $this->otp->issue($user, $request->ip(), $request->userAgent());
        } catch (Throwable $e) {
            Log::error('Sign-in code email could not be sent.', [
                'user_id' => $user->id,
                'exception' => $e::class,
            ]);

            throw ValidationException::withMessages([
                'email' => 'We could not send your verification code right now. Please try again shortly.',
            ]);
        }

        $this->audit->log('otp_issued', 'authentication', $user, 'Sign-in code issued', user: $user);
        $request->session()->put(self::CHALLENGE_SESSION_KEY, $otp->id);

        return redirect()->route('otp.show');
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            $this->audit->log('logout', 'authentication', $request->user(), 'Signed out');
        }
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out securely.');
    }

    private function throttle(string $key, int $maxAttempts, int $decaySeconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                'email' => "Too many sign-in requests. Please try again in {$minutes} minute(s).",
            ]);
        }

        RateLimiter::hit($key, $decaySeconds);
    }
}
