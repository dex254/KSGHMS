<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['category_id', 'total_rooms', 'rooms_out_of_service', 'rooms_occupied', 'rooms_slept_in'])]
class HousekeepingRoomFigure extends Model
{
    public function category(): BelongsTo
    {
        return $this->belongsTo(OperationalCategory::class, 'category_id');
    }
}
