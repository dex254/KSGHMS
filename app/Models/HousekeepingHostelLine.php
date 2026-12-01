<?php

namespace App\Models;

use App\Services\Pricing\PriceCatalogue;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One package of a hostel on a daily report: a room category and board
 * basis, with participant and staff rooms at the campus price-list rates
 * captured when the report was saved.
 */
#[Fillable(['hostel_id', 'category_id', 'board_basis', 'participant_rooms', 'participant_rate', 'staff_rooms', 'staff_rate'])]
class HousekeepingHostelLine extends Model
{
    protected function casts(): array
    {
        return ['participant_rate' => 'decimal:2', 'staff_rate' => 'decimal:2'];
    }

    public function hostel(): BelongsTo
    {
        return $this->belongsTo(Hostel::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(OperationalCategory::class, 'category_id');
    }

    public function boardLabel(): ?string
    {
        return PriceCatalogue::BOARDS[$this->board_basis] ?? null;
    }

    public function amount(): float
    {
        return round($this->participant_rooms * (float) $this->participant_rate + $this->staff_rooms * (float) $this->staff_rate, 2);
    }
}
