<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true).' Printer';
        $regular = fake()->numberBetween(4500, 35000);

        return [
            'category_id' => Category::factory(),
            'brand_id' => Brand::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'sku' => 'ZX-'.strtoupper(Str::random(8)),
            'short_description' => fake()->sentence(),
            'description' => fake()->paragraphs(2, true),
            'regular_price' => $regular,
            'discount_price' => null,
            'stock_quantity' => 10,
            'stock_status' => StockStatus::InStock,
            'status' => ProductStatus::Active,
            'is_featured' => false,
        ];
    }

    public function featured(): static
    {
        return $this->state(['is_featured' => true]);
    }

    public function draft(): static
    {
        return $this->state(['status' => ProductStatus::Draft]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => ProductStatus::Inactive]);
    }

    public function outOfStock(): static
    {
        return $this->state([
            'stock_quantity' => 0,
            'stock_status' => StockStatus::OutOfStock,
        ]);
    }

    public function discounted(float $discountPrice): static
    {
        return $this->state(['discount_price' => $discountPrice]);
    }
}
