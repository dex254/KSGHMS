<?php

namespace App\Models;

use App\Models\Concerns\IsOperationalRecord;
use App\Services\Records\Calculations;
use Database\Factories\HospitalityRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'campus_id', 'reporting_date', 'category_id', 'service_type', 'service_description',
    'guests_served', 'ksg_staff_served', 'external_guests_served', 'event_nature',
    'resources_required', 'resources_utilised', 'additional_costs', 'duration_hours', 'notes',
    'responsible_staff_id',
])]
class HospitalityRecord extends Model
{
    /** @use HasFactory<HospitalityRecordFactory> */
    use HasFactory, IsOperationalRecord;

    protected function casts(): array
    {
        return ['additional_costs' => 'decimal:2', 'duration_hours' => 'decimal:2'];
    }

    public static function correctableFields(): array
    {
        return [
            'guests_served' => 'Guests served',
            'ksg_staff_served' => 'KSG staff served',
            'external_guests_served' => 'External guests served',
            'service_type' => 'Type of service provided',
            'service_description' => 'Service description',
            'resources_utilised' => 'Resources utilised',
            'additional_costs' => 'Additional operational costs',
            'duration_hours' => 'Service duration (hours)',
            'notes' => 'Additional notes',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(OperationalCategory::class, 'category_id');
    }

    public function displayTitle(): string
    {
        return ($this->category?->name ?? $this->service_type ?? 'Hospitality service').' – '.$this->reporting_date->format('j M Y');
    }

    public function recalculate(): void
    {
        $this->total_beneficiaries = Calculations::sum($this->guests_served, $this->ksg_staff_served, $this->external_guests_served);
    }
}
