<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['category_id', 'participants'])]
class CateringParticipantCount extends Model
{
    public function category(): BelongsTo
    {
        return $this->belongsTo(OperationalCategory::class, 'category_id');
    }
}
