<?php

namespace App\Models;

use App\Models\Concerns\IsOperationalRecord;
use App\Services\Records\Calculations;
use Database\Factories\CateringDailyRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['campus_id', 'reporting_date', 'department', 'paid_staff', 'unpaid_staff', 'other_participants', 'notes', 'responsible_staff_id'])]
class CateringDailyRecord extends Model
{
    /** @use HasFactory<CateringDailyRecordFactory> */
    use HasFactory, IsOperationalRecord;

    public static function correctableFields(): array
    {
        return [
            'paid_staff' => 'Paid KSG staff fed',
            'unpaid_staff' => 'Unpaid KSG staff fed',
            'other_participants' => 'Other participants fed',
            'department' => 'Department / unit',
            'notes' => 'Additional notes',
        ];
    }

    public function participantCounts(): HasMany
    {
        return $this->hasMany(CateringParticipantCount::class);
    }

    public function mealCounts(): HasMany
    {
        return $this->hasMany(CateringMealCount::class);
    }

    public function displayTitle(): string
    {
        return 'Daily catering report – '.$this->reporting_date->format('j M Y');
    }

    public function recalculate(): void
    {
        $totals = Calculations::catering((int) $this->paid_staff, (int) $this->unpaid_staff, (int) $this->other_participants);
        $this->total_staff = $totals['total_staff'];
        $this->total_participants = $totals['total_participants'];
    }
}
