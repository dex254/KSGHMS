<?php

namespace App\Services\Auth;

use App\Mail\LoginOtpMail;
use App\Models\LoginOtp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Issues, re-sends and verifies one-time sign-in codes.
 *
 * Security notes:
 *  - Only an HMAC of the code, bound to the challenge id, is stored.
 *  - Mail is sent synchronously so the plain code is never serialised into the jobs table.
 *  - Nothing in here logs the code.
 */
class OtpService
{
    /** Start a new login attempt for the user and email the code. */
    public function issue(User $user, ?string $ip, ?string $userAgent): LoginOtp
    {
        // Any earlier, unfinished attempt for this user is superseded.
        LoginOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => now()]);

        $otp = new LoginOtp;
        $otp->forceFill([
            'user_id' => $user->id,
            'code_hash' => '',
            'sent_at' => now(),
            'expires_at' => now()->addMinutes($this->ttl()),
            'ip_address' => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 512) : null,
        ])->save();

        $this->sendNewCode($otp, $user);

        return $otp;
    }

    /** Replace the code on an existing attempt and email it again. */
    public function resend(LoginOtp $otp): LoginOtp
    {
        $otp->forceFill([
            'attempts' => 0,
            'resend_count' => $otp->resend_count + 1,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes($this->ttl()),
        ]);

        $this->sendNewCode($otp, $otp->user);

        return $otp;
    }

    public function canResend(LoginOtp $otp): bool
    {
        return $otp->consumed_at === null
            && $otp->invalidated_at === null
            && $otp->resend_count < config('ksg.otp.max_resends')
            && $this->secondsUntilResend($otp) === 0;
    }

    public function secondsUntilResend(LoginOtp $otp): int
    {
        $available = $otp->sent_at->copy()->addSeconds(config('ksg.otp.resend_cooldown'));

        return max(0, (int) ceil(now()->diffInSeconds($available, false)));
    }

    public function resendsRemaining(LoginOtp $otp): int
    {
        return max(0, config('ksg.otp.max_resends') - $otp->resend_count);
    }

    public function verify(LoginOtp $otp, string $code): OtpVerificationResult
    {
        return DB::transaction(function () use ($otp, $code) {
            /** @var LoginOtp $otp */
            $otp = LoginOtp::query()->lockForUpdate()->findOrFail($otp->id);

            if ($otp->consumed_at !== null || $otp->invalidated_at !== null) {
                return OtpVerificationResult::Locked;
            }

            if ($otp->isExpired()) {
                return OtpVerificationResult::Expired;
            }

            if (! hash_equals($otp->code_hash, $this->hash($otp, $code))) {
                $otp->attempts++;

                if ($otp->attempts >= config('ksg.otp.max_attempts')) {
                    $otp->invalidated_at = now();
                    $otp->save();

                    return OtpVerificationResult::Locked;
                }

                $otp->save();

                return OtpVerificationResult::Invalid;
            }

            $otp->consumed_at = now();
            $otp->save();

            return OtpVerificationResult::Verified;
        });
    }

    private function sendNewCode(LoginOtp $otp, User $user): void
    {
        $code = $this->generateCode();

        $otp->code_hash = $this->hash($otp, $code);
        $otp->save();

        Mail::to($user->email)->send(new LoginOtpMail($user, $code, $this->ttl()));
    }

    private function generateCode(): string
    {
        $length = config('ksg.otp.length');

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    private function hash(LoginOtp $otp, string $code): string
    {
        return hash_hmac('sha256', $otp->id.'|'.$code, config('app.key'));
    }

    private function ttl(): int
    {
        return config('ksg.otp.ttl');
    }
}
