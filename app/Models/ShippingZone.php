<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'charge', 'free_above_amount', 'estimated_days', 'is_active', 'sort_order'])]
class ShippingZone extends Model
{
    protected function casts(): array
    {
        return [
            'charge' => 'decimal:2',
            'free_above_amount' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function calculateChargeForSubtotal(float $subtotal, ?float $globalFreeThreshold = null): float
    {
        $zoneThreshold = $this->free_above_amount !== null ? (float) $this->free_above_amount : null;

        if ($zoneThreshold !== null && $zoneThreshold > 0 && $subtotal >= $zoneThreshold) {
            return 0.0;
        }

        if ($globalFreeThreshold !== null && $globalFreeThreshold > 0 && $subtotal >= $globalFreeThreshold) {
            return 0.0;
        }

        return (float) $this->charge;
    }

    /**
     * @param  Builder<ShippingZone>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
