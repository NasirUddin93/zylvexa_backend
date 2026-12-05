<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'category_id',
    'brand_id',
    'name',
    'slug',
    'sku',
    'short_description',
    'description',
    'regular_price',
    'discount_price',
    'stock_quantity',
    'stock_status',
    'status',
    'is_featured',
])]
class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'regular_price' => 'decimal:2',
            'discount_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'stock_status' => StockStatus::class,
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product): void {
            if (blank($product->slug)) {
                $product->slug = Str::slug($product->name);
            }
        });

        static::saving(function (Product $product): void {
            if ($product->stock_quantity <= 0) {
                $product->stock_quantity = 0;
                $product->stock_status = StockStatus::OutOfStock;
            } elseif ($product->isDirty('stock_quantity') && $product->stock_quantity > 0 && $product->stock_status === StockStatus::OutOfStock) {
                $product->stock_status = StockStatus::InStock;
            }
        });
    }

    public function effectivePrice(): string
    {
        if ($this->discount_price !== null && (float) $this->discount_price > 0 && (float) $this->discount_price < (float) $this->regular_price) {
            return (string) $this->discount_price;
        }

        return (string) $this->regular_price;
    }

    public function hasDiscount(): bool
    {
        return $this->discount_price !== null
            && (float) $this->discount_price > 0
            && (float) $this->discount_price < (float) $this->regular_price;
    }

    public function discountPercentage(): ?int
    {
        if (! $this->hasDiscount() || (float) $this->regular_price <= 0) {
            return null;
        }

        return (int) round((((float) $this->regular_price - (float) $this->discount_price) / (float) $this->regular_price) * 100);
    }

    public function isOrderable(int $quantity = 1): bool
    {
        return $this->status === ProductStatus::Active
            && $this->stock_status === StockStatus::InStock
            && $this->stock_quantity >= $quantity
            && $quantity > 0;
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductSpecificationValue, $this>
     */
    public function specificationValues(): HasMany
    {
        return $this->hasMany(ProductSpecificationValue::class);
    }

    /**
     * @return HasMany<InventoryTransaction, $this>
     */
    public function inventoryTransactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class)->latest('created_at');
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeFeatured(Builder $query): void
    {
        $query->where('is_featured', true);
    }
}
