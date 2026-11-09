<?php

namespace App\Models;

use App\Enums\OperationalModule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['module', 'is_required', 'frequency', 'effective_from'])]
class CampusReportingRequirement extends Model
{
    protected function casts(): array
    {
        return [
            'module' => OperationalModule::class,
            'is_required' => 'boolean',
            'effective_from' => 'date',
        ];
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /** Is a submission required on the given date? */
    public function appliesOn(Carbon $date): bool
    {
        if (! $this->is_required || $date->lt($this->effective_from)) {
            return false;
        }

        return $this->frequency !== 'weekdays' || $date->isWeekday();
    }
}
