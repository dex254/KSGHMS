<?php

namespace App\Models\Concerns;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\CorrectionRequest;
use App\Models\PricingConfiguration;
use App\Models\RecordAmendment;
use App\Models\User;
use App\Services\Records\RecordDeadline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Shared ownership metadata, relations and workflow helpers for the
 * catering, housekeeping, hospitality and conference records.
 *
 * Ownership columns (created_by, entered_by, submitted_by, ...) are never
 * mass assignable: they are set by RecordWorkflow from the authenticated user.
 */
trait IsOperationalRecord
{
    public function initializeIsOperationalRecord(): void
    {
        $this->mergeCasts([
            'status' => RecordStatus::class,
            'reporting_date' => 'date',
            'entered_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'locked_at' => 'datetime',
            'amended_at' => 'datetime',
            'is_late' => 'boolean',
            'pricing_snapshot' => 'array',
            'projected_cost' => 'decimal:2',
            'projected_revenue' => 'decimal:2',
            'prices_frozen_at' => 'datetime',
        ]);
    }

    /**
     * Fields that can be changed through a correction request, with labels.
     *
     * @return array<string, string>
     */
    abstract public static function correctableFields(): array;

    /** Short human title used in lists and notifications. */
    abstract public function displayTitle(): string;

    /** Recalculate stored derived figures (totals, rates). */
    abstract public function recalculate(): void;

    public function module(): OperationalModule
    {
        return OperationalModule::fromModel($this);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function responsibleStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_staff_id');
    }

    /** The campus price list the record's projected amounts were calculated with. */
    public function pricingConfiguration(): BelongsTo
    {
        return $this->belongsTo(PricingConfiguration::class);
    }

    public function corrections(): MorphMany
    {
        return $this->morphMany(CorrectionRequest::class, 'record')->latest('requested_at');
    }

    public function amendments(): MorphMany
    {
        return $this->morphMany(RecordAmendment::class, 'record')->latest('amended_at');
    }

    public function activity(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->orderBy('created_at')->orderBy('id');
    }

    /** @param  array<int>|null  $campusIds  null = no restriction */
    public function scopeForCampuses(Builder $query, ?array $campusIds): void
    {
        if ($campusIds !== null) {
            $query->whereIn($this->qualifyColumn('campus_id'), $campusIds);
        }
    }

    public function scopeCompleted(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('status'), RecordStatus::completedValues());
    }

    public function scopeBetweenDates(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->whereBetween($this->qualifyColumn('reporting_date'), [$from->toDateString(), $to->toDateString()]);
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isDraft(): bool
    {
        return $this->status === RecordStatus::Draft;
    }

    /** Ordinary editing is possible only before the record is locked or reviewed. */
    public function isEditable(): bool
    {
        return ! $this->isLocked()
            && in_array($this->status, [RecordStatus::Draft, RecordStatus::Submitted, RecordStatus::Rejected], true);
    }

    /** An approved correction request is waiting to be applied. */
    public function approvedCorrection(): ?CorrectionRequest
    {
        return $this->corrections()->where('status', 'approved')->first();
    }

    public function pendingCorrection(): ?CorrectionRequest
    {
        return $this->corrections()->where('status', 'pending')->first();
    }

    public function deadline(): Carbon
    {
        return app(RecordDeadline::class)->for($this->reporting_date);
    }

    public function url(): string
    {
        return route($this->module()->routePrefix().'.show', $this);
    }

    /**
     * Correctable fields that hold numbers (rendered as number inputs).
     *
     * @return array<int, string>
     */
    public function numericCorrectableFields(): array
    {
        return collect(static::correctableFields())->keys()
            ->filter(fn (string $field) => is_int($this->getAttribute($field)) || is_float($this->getAttribute($field))
                || str_starts_with((string) ($this->getCasts()[$field] ?? ''), 'decimal'))
            ->values()->all();
    }

    /** @return array<string, mixed> */
    public function correctableValues(): array
    {
        return collect(static::correctableFields())
            ->mapWithKeys(fn ($label, $field) => [$field => $this->getAttributeValue($field) instanceof \DateTimeInterface
                ? $this->getAttributeValue($field)->format('Y-m-d')
                : $this->getAttributeValue($field)])
            ->all();
    }
}
