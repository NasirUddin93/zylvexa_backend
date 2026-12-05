<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'order_number',
    'user_id',
    'idempotency_key',
    'status',
    'customer_name',
    'customer_email',
    'customer_phone',
    'delivery_address',
    'city',
    'district',
    'shipping_zone_id',
    'shipping_zone_name',
    'order_notes',
    'subtotal_amount',
    'discount_amount',
    'shipping_amount',
    'shipping_overridden',
    'total_amount',
    'payment_method_id',
    'payment_method_code',
    'payment_method_name',
    'payment_status',
    'stock_deducted_at',
    'stock_restored_at',
    'confirmed_at',
    'shipped_at',
    'delivered_at',
    'cancelled_at',
    'cancellation_reason',
])]
class Order extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'subtotal_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'shipping_overridden' => 'boolean',
            'total_amount' => 'decimal:2',
            'stock_deducted_at' => 'datetime',
            'stock_restored_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public static function generateOrderNumber(?string $prefix = null): string
    {
        $prefix = $prefix ?: ShopSetting::current()->order_number_prefix ?: 'ZXO';
        $dateSegment = now()->format('Ym');

        do {
            $orderNumber = sprintf('%s-%s-%s', strtoupper($prefix), $dateSegment, Str::upper(Str::random(6)));
        } while (static::query()->where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ShippingZone, $this>
     */
    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('created_at')->latest('id');
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * @return HasMany<InventoryTransaction, $this>
     */
    public function inventoryTransactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class)->latest('created_at');
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', OrderStatus::open());
    }
}
