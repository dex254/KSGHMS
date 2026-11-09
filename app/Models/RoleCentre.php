<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name', 'description', 'priority', 'modules', 'is_active'])]
class RoleCentre extends Model
{
    protected function casts(): array
    {
        return [
            'modules' => 'array',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }
}
