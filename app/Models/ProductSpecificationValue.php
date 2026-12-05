<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'specification_definition_id', 'value'])]
class ProductSpecificationValue extends Model
{
    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<SpecificationDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(SpecificationDefinition::class, 'specification_definition_id');
    }
}
