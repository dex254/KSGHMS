<?php

namespace App\Models;

use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use Database\Factories\PricingConfigurationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A campus price list for one operational module, valid from its effective
 * start date. Workflow columns (configured_by, approved_by, ...) are set by
 * PricingWorkflow from the authenticated user and are never mass assignable.
 */
#[Fillable(['campus_id', 'module', 'effective_from', 'effective_to', 'notes'])]
class PricingConfiguration extends Model
{
    /** @use HasFactory<PricingConfigurationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'module' => OperationalModule::class,
            'status' => PricingStatus::class,
            'effective_from' => 'date',
            'effective_to' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'activated_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PricingItem::class)->orderBy('id');
    }

    public function configurer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'configured_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    public function activity(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->orderBy('created_at')->orderBy('id');
    }

    public function scopeForCampusModule(Builder $query, int $campusId, OperationalModule $module): void
    {
        $query->where('campus_id', $campusId)->where('module', $module->value);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', PricingStatus::Active->value);
    }

    /** Active price lists that apply on the given date. */
    public function scopeEffectiveOn(Builder $query, Carbon $date): void
    {
        $query->active()
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }

    /** Active price lists that have not taken effect yet. */
    public function scopeUpcoming(Builder $query): void
    {
        $query->active()->whereDate('effective_from', '>', today());
    }

    /**
     * Where an active list sits in time: current, scheduled or ended.
     * Other statuses report their workflow status.
     */
    public function phase(): string
    {
        if ($this->status !== PricingStatus::Active) {
            return $this->status->label();
        }

        return match (true) {
            $this->effective_from->isAfter(today()) => 'Scheduled',
            $this->effective_to !== null && $this->effective_to->isBefore(today()) => 'Ended',
            default => 'Current',
        };
    }

    public function phaseBadge(): string
    {
        return match ($this->phase()) {
            'Scheduled' => 'bg-sky-50 text-sky-800 ring-sky-300',
            'Ended' => 'bg-neutral-100 text-neutral-600 ring-neutral-300',
            default => $this->status->badge(),
        };
    }

    /** @return array<string, float> pricing key => unit price */
    public function rates(): array
    {
        return $this->items->mapWithKeys(fn (PricingItem $item) => [$item->pricing_key => (float) $item->unit_price])->all();
    }

    public function periodLabel(): string
    {
        return $this->effective_from->format('j M Y').' – '.($this->effective_to?->format('j M Y') ?? 'until replaced');
    }

    public function displayTitle(): string
    {
        return $this->module->label().' prices – '.$this->campus->name;
    }

    public function url(): string
    {
        return route('pricing.show', $this);
    }
}
