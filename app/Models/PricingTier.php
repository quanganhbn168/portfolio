<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một bậc giá: từ `min_quantity` đơn vị trở lên, mỗi đơn vị tính `unit_price` đồng. */
class PricingTier extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['min_quantity' => 'integer', 'unit_price' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PricingPlan::class, 'pricing_plan_id');
    }
}
