<?php

namespace App\Models;

use App\Enums\OperationalModule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['module', 'name', 'description', 'sort_order', 'is_active'])]
class OperationalCategory extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'module' => OperationalModule::class];
    }

    public function scopeFor(Builder $query, OperationalModule $module, bool $activeOnly = true): void
    {
        $query->where('module', $module->value)
            ->when($activeOnly, fn (Builder $q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
