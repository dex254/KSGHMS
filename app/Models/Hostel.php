<?php

namespace App\Models;

use Database\Factories\HostelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A campus hostel (e.g. Wamalwa Hostel at Nairobi). Housekeepers name it
 * the first time they report on it; after that only administrators rename it
 * or change its room categories, which set the rates its rooms are charged at.
 */
#[Fillable(['campus_id', 'name', 'created_by'])]
class Hostel extends Model
{
    /** @use HasFactory<HostelFactory> */
    use HasFactory;

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /** Room categories of the charge sheet this hostel offers. */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(OperationalCategory::class, 'hostel_room_categories', 'hostel_id', 'category_id')->orderBy('sort_order')->orderBy('name');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(HousekeepingHostelLine::class);
    }
}
