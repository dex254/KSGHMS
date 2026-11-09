<?php

namespace App\Models;

use App\Enums\CorrectionStatus;
use App\Enums\OperationalModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A request to change a locked record. Values are written by
 * CorrectionService only, never mass assigned from a request.
 */
class CorrectionRequest extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => CorrectionStatus::class,
            'module' => OperationalModule::class,
            'reporting_date' => 'date',
            'original_values' => 'array',
            'proposed_values' => 'array',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function record(): MorphTo
    {
        return $this->morphTo();
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function amendment(): HasOne
    {
        return $this->hasOne(RecordAmendment::class);
    }

    /** @param  array<int>|null  $campusIds */
    public function scopeForCampuses(Builder $query, ?array $campusIds): void
    {
        if ($campusIds !== null) {
            $query->whereIn('campus_id', $campusIds);
        }
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', CorrectionStatus::Pending->value);
    }
}
