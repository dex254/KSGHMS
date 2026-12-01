<?php

namespace App\Models;

use App\Models\Concerns\IsOperationalRecord;
use App\Services\Records\Calculations;
use Database\Factories\HousekeepingDailyRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'campus_id', 'reporting_date', 'total_rooms', 'rooms_out_of_service', 'participant_rooms', 'staff_rooms',
    'maintenance_issues', 'incidents', 'operational_notes', 'comments', 'responsible_staff_id',
])]
class HousekeepingDailyRecord extends Model
{
    /** @use HasFactory<HousekeepingDailyRecordFactory> */
    use HasFactory, IsOperationalRecord;

    protected function casts(): array
    {
        return ['occupancy_rate' => 'float'];
    }

    /** Occupied rooms come from the hostel lines, so only the inventory and notes are corrected directly. */
    public static function correctableFields(): array
    {
        return [
            'total_rooms' => 'Total rooms available',
            'rooms_out_of_service' => 'Rooms out of service',
            'maintenance_issues' => 'Maintenance issues',
            'incidents' => 'Room-related incidents',
            'comments' => 'Additional comments',
        ];
    }

    public function hostelLines(): HasMany
    {
        return $this->hasMany(HousekeepingHostelLine::class)->orderBy('id');
    }

    public function displayTitle(): string
    {
        return 'Daily housekeeping report – '.$this->reporting_date->format('j M Y');
    }

    /** Accommodation revenue at the rates entered per hostel; null when no hostel was reported. */
    public function hostelRevenue(): ?float
    {
        $lines = $this->hostelLines;

        return $lines->isEmpty() ? null : round($lines->sum(fn (HousekeepingHostelLine $line) => $line->amount()), 2);
    }

    public function recalculate(): void
    {
        $this->rooms_occupied = (int) $this->participant_rooms + (int) $this->staff_rooms;
        $figures = Calculations::housekeeping((int) $this->total_rooms, (int) $this->rooms_out_of_service, (int) $this->rooms_occupied);
        $this->available_rooms = $figures['available_rooms'];
        $this->vacant_rooms = $figures['vacant_rooms'];
        $this->occupancy_rate = $figures['occupancy_rate'];
    }
}
