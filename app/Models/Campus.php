<?php

namespace App\Models;

use App\Enums\OperationalModule;
use Database\Factories\CampusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'location', 'description', 'administrator_id', 'housekeeper_id',
    'contact_email', 'contact_phone', 'is_active',
])]
class Campus extends Model
{
    /** @use HasFactory<CampusFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'deactivated_at' => 'datetime'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('is_primary')->withTimestamps();
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_id');
    }

    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id');
    }

    public function hostels(): HasMany
    {
        return $this->hasMany(Hostel::class)->orderBy('name');
    }

    public function reportingRequirements(): HasMany
    {
        return $this->hasMany(CampusReportingRequirement::class);
    }

    public function requirementFor(OperationalModule $module): ?CampusReportingRequirement
    {
        return $this->reportingRequirements->firstWhere('module', $module);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Create default requirements: catering and housekeeping required daily. */
    public function ensureReportingRequirements(): void
    {
        foreach (OperationalModule::cases() as $module) {
            $this->reportingRequirements()->firstOrCreate(['module' => $module->value], [
                'is_required' => $module->isDailyReport(),
                'frequency' => 'daily',
                'effective_from' => ($this->created_at ?? now())->toDateString(),
            ]);
        }
        $this->unsetRelation('reportingRequirements');
    }
}
