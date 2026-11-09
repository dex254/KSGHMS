<?php

namespace App\Models;

use App\Models\Concerns\IsOperationalRecord;
use App\Services\Records\Calculations;
use Database\Factories\HousekeepingDailyRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'campus_id', 'reporting_date', 'housekeeper_id', 'total_rooms', 'rooms_out_of_service',
    'rooms_occupied', 'rooms_slept_in', 'maintenance_issues', 'incidents', 'operational_notes',
    'comments', 'responsible_staff_id',
])]
class HousekeepingDailyRecord extends Model
{
    /** @use HasFactory<HousekeepingDailyRecordFactory> */
    use HasFactory, IsOperationalRecord;

    protected function casts(): array
    {
        return ['occupancy_rate' => 'float'];
    }

    public static function correctableFields(): array
    {
        return [
            'total_rooms' => 'Total rooms available',
            'rooms_out_of_service' => 'Rooms out of service',
            'rooms_occupied' => 'Rooms occupied',
            'rooms_slept_in' => 'Rooms slept in',
            'maintenance_issues' => 'Maintenance issues',
            'incidents' => 'Room-related incidents',
            'comments' => 'Additional comments',
        ];
    }

    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id');
    }

    public function roomFigures(): HasMany
    {
        return $this->hasMany(HousekeepingRoomFigure::class);
    }

    public function displayTitle(): string
    {
        return 'Daily housekeeping report – '.$this->reporting_date->format('j M Y');
    }

    public function recalculate(): void
    {
        $figures = Calculations::housekeeping((int) $this->total_rooms, (int) $this->rooms_out_of_service, (int) $this->rooms_occupied);
        $this->available_rooms = $figures['available_rooms'];
        $this->vacant_rooms = $figures['vacant_rooms'];
        $this->occupancy_rate = $figures['occupancy_rate'];
    }
}
