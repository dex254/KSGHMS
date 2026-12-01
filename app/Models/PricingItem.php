<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unit price inside a campus price list (e.g. "Paid KSG staff – KES 500 per person").
 */
#[Fillable(['pricing_key', 'category_id', 'label', 'unit', 'unit_price'])]
class PricingItem extends Model
{
    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2'];
    }

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(PricingConfiguration::class, 'pricing_configuration_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(OperationalCategory::class, 'category_id');
    }
}
