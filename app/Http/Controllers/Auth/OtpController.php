<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginOtp;
use App\Services\AuditLogger;
use App\Services\Auth\OtpService;
use App\Services\Auth\OtpVerificationResult;
use App\Services\Auth\RoleCentreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class OtpController extends Controller
{
    public function __construct(
        private OtpService $otp,
        private RoleCentreResolver $resolver,
        private AuditLogger $audit,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($decoy = $this->decoy($request)) {
            $elapsed = now()->timestamp - $decoy['sent_at'];

            return view('auth.verify-otp', [
                'maskedEmail' => $this->mask($decoy['decoy']),
                'expiresIn' => max(0, config('ksg.otp.ttl') * 60 - $elapsed),
                'resendIn' => max(0, config('ksg.otp.resend_cooldown') - $elapsed),
                'resendsRemaining' => max(0, config('ksg.otp.max_resends') - $decoy['resends']),
            ]);
        }

        $challenge = $this->challenge($request);

        if (! $challenge) {
            return $this->restart($request, 'Your sign-in session has ended. Please enter your email address again.');
        }

        return view('auth.verify-otp', [
            'maskedEmail' => $this->mask($challenge->user->email),
            'expiresIn' => max(0, (int) now()->diffInSeconds($challenge->expires_at, false)),
            'resendIn' => $this->otp->secondsUntilResend($challenge),
            'resendsRemaining' => $this->otp->resendsRemaining($challenge),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'digits:'.config('ksg.otp.length')],
        ], [
            'code.required' => 'Please enter the verification code sent to your email.',
            'code.digits' => 'The verification code must be '.config('ksg.otp.length').' digits.',
        ]);

        if ($decoy = $this->decoy($request)) {
            return $this->verifyDecoy($request, $decoy);
        }

        $challenge = $this->challenge($request);

        if (! $challenge) {
            return $this->restart($request, 'Your sign-in session has ended. Please enter your email address again.');
        }

        $ipKey = 'otp-verify-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 20)) {
            throw ValidationException::withMessages([
                'code' => 'Too many verification attempts. Please wait a few minutes and try again.',
            ]);
        }
        RateLimiter::hit($ipKey, 600);

        $result = $this->otp->verify($challenge, $request->string('code')->toString());

        if ($result !== OtpVerificationResult::Verified) {
            $this->audit->log('login_failed', 'authentication', $challenge->user, 'Sign-in code rejected: '.strtolower($result->name), user: $challenge->user);
        }

        if ($result === OtpVerificationResult::Locked) {
            return $this->restart($request, $result->message());
        }

        if ($result !== OtpVerificationResult::Verified) {
            throw ValidationException::withMessages(['code' => $result->message()]);
        }

        $user = $challenge->user;

        // Re-check authorisation at the moment of sign-in.
        $resolved = $this->resolver->resolve($user);
        if (! $resolved) {
            return $this->restart($request, 'Your staff account is not currently authorised to access the system. Please contact ICT support.');
        }

        $request->session()->forget(LoginController::CHALLENGE_SESSION_KEY);

        Auth::login($user);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('login', 'authentication', $user, 'Signed in to '.$resolved->roleCentre->name, user: $user);

        return redirect()->intended(route('dashboard'));
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($decoy = $this->decoy($request)) {
            $elapsed = now()->timestamp - $decoy['sent_at'];
            if ($decoy['resends'] >= config('ksg.otp.max_resends')) {
                return back()->withErrors(['code' => 'You have reached the maximum number of resend requests. Please start the sign-in process again.']);
            }
            if ($elapsed < config('ksg.otp.resend_cooldown')) {
                return back()->withErrors(['code' => 'Please wait '.(config('ksg.otp.resend_cooldown') - $elapsed).' seconds before requesting a new code.']);
            }
            $request->session()->put(LoginController::CHALLENGE_SESSION_KEY, ['sent_at' => now()->timestamp, 'attempts' => 0, 'resends' => $decoy['resends'] + 1] + $decoy);

            return back()->with('status', 'A new verification code has been sent to your email address.');
        }

        $challenge = $this->challenge($request);

        if (! $challenge) {
            return $this->restart($request, 'Your sign-in session has ended. Please enter your email address again.');
        }

        if (! $this->otp->canResend($challenge)) {
            $message = $this->otp->resendsRemaining($challenge) === 0
                ? 'You have reached the maximum number of resend requests. Please start the sign-in process again.'
                : 'Please wait '.$this->otp->secondsUntilResend($challenge).' seconds before requesting a new code.';

            return back()->withErrors(['code' => $message]);
        }

        $sendKey = 'otp-send:'.$challenge->user->email;
        if (RateLimiter::tooManyAttempts($sendKey, config('ksg.otp.max_sends_per_hour'))) {
            return back()->withErrors(['code' => 'Too many codes have been requested for this account. Please try again later.']);
        }
        RateLimiter::hit($sendKey, 3600);

        try {
            $this->otp->resend($challenge);
            $this->audit->log('otp_issued', 'authentication', $challenge->user, 'Sign-in code re-sent', user: $challenge->user);
        } catch (Throwable $e) {
            Log::error('Sign-in code email could not be re-sent.', [
                'user_id' => $challenge->user_id,
                'exception' => $e::class,
            ]);

            return back()->withErrors(['code' => 'We could not send a new code right now. Please try again shortly.']);
        }

        return back()->with('status', 'A new verification code has been sent to your email address.');
    }

    /**
     * A placeholder challenge for an address that may not sign in. It
     * behaves like a real one but no code can ever verify.
     *
     * @return array{decoy: string, sent_at: int, attempts: int, resends: int}|null
     */
    private function decoy(Request $request): ?array
    {
        $value = $request->session()->get(LoginController::CHALLENGE_SESSION_KEY);

        return is_array($value) && isset($value['decoy']) ? $value : null;
    }

    private function verifyDecoy(Request $request, array $decoy): RedirectResponse
    {
        $decoy['attempts']++;
        $request->session()->put(LoginController::CHALLENGE_SESSION_KEY, $decoy);

        if ($decoy['attempts'] >= config('ksg.otp.max_attempts')) {
            return $this->restart($request, OtpVerificationResult::Locked->message());
        }
        if (now()->timestamp - $decoy['sent_at'] > config('ksg.otp.ttl') * 60) {
            throw ValidationException::withMessages(['code' => OtpVerificationResult::Expired->message()]);
        }

        throw ValidationException::withMessages(['code' => OtpVerificationResult::Invalid->message()]);
    }

    /** The login attempt bound to this browser session, if it is still open. */
    private function challenge(Request $request): ?LoginOtp
    {
        $id = $request->session()->get(LoginController::CHALLENGE_SESSION_KEY);

        if (! is_string($id)) {
            return null;
        }

        $otp = LoginOtp::query()->with('user')->find($id);

        if (! $otp || $otp->consumed_at || $otp->invalidated_at || ! $otp->user?->is_active) {
            return null;
        }

        return $otp;
    }

    private function restart(Request $request, string $message): RedirectResponse
    {
        $request->session()->forget(LoginController::CHALLENGE_SESSION_KEY);

        return redirect()->route('login')->withErrors(['email' => $message]);
    }

    private function mask(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2) + [1 => ''];

        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.str_repeat('•', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }
}
