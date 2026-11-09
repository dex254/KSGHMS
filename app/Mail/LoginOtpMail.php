<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Deliberately NOT ShouldQueue: queuing would persist the plain code in the jobs table.
 */
class LoginOtpMail extends Mailable
{
    use Queueable;

    public function __construct(
        public User $user,
        public string $code,
        public int $ttlMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your '.config('ksg.system_short_name').' sign-in verification code',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.login-otp');
    }
}
