<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['category_id', 'specification_group_id', 'name', 'code', 'unit', 'input_type', 'sort_order', 'is_filterable'])]
class SpecificationDefinition extends Model
{
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_filterable' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SpecificationDefinition $definition): void {
            if (blank($definition->code)) {
                $definition->code = Str::slug($definition->name, '_');
            }
        });
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<SpecificationGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(SpecificationGroup::class, 'specification_group_id');
    }

    /**
     * @return HasMany<ProductSpecificationValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(ProductSpecificationValue::class);
    }
}
