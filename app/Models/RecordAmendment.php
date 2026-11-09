<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Preserved before/after values of an approved amendment. Never updated.
 */
class RecordAmendment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'original_values' => 'array',
            'amended_values' => 'array',
            'approved_at' => 'datetime',
            'amended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Record amendments are immutable.'));
        static::deleting(fn () => throw new \LogicException('Record amendments cannot be deleted.'));
    }

    public function record(): MorphTo
    {
        return $this->morphTo();
    }

    public function correctionRequest(): BelongsTo
    {
        return $this->belongsTo(CorrectionRequest::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function amender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'amended_by');
    }
}
