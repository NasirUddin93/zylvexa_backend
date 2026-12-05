<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sort_order'])]
class SpecificationGroup extends Model
{
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<SpecificationDefinition, $this>
     */
    public function definitions(): HasMany
    {
        return $this->hasMany(SpecificationDefinition::class)->orderBy('sort_order');
    }
}
