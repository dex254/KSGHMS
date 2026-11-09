<?php

namespace App\Services\Auth;

enum OtpVerificationResult
{
    case Verified;
    case Invalid;
    case Expired;
    case Locked;

    public function message(): string
    {
        return match ($this) {
            self::Verified => 'Verified.',
            self::Invalid => 'The verification code is incorrect. Please check the code and try again.',
            self::Expired => 'This verification code has expired. Request a new code to continue.',
            self::Locked => 'Too many incorrect attempts. For your security, please start the sign-in process again.',
        };
    }
}
