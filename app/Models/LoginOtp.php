<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single login attempt (OTP challenge). Never stores the plain code.
 */
#[Hidden(['code_hash'])]
class LoginOtp extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'resend_count' => 'integer',
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** Still usable: not consumed, not invalidated, not expired. */
    public function isPending(): bool
    {
        return $this->consumed_at === null
            && $this->invalidated_at === null
            && ! $this->isExpired();
    }
}
