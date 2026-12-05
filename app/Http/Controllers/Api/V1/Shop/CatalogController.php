<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->active()
            ->withCount(['products as active_products_count' => fn (Builder $query) => $query->where('status', ProductStatus::Active)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->getKey(),
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'image_path' => $category->image_path,
                'products_count' => $category->active_products_count,
            ]);

        return response()->json(['data' => $categories]);
    }

    public function brands(): JsonResponse
    {
        $brands = Brand::query()
            ->active()
            ->withCount(['products as active_products_count' => fn (Builder $query) => $query->where('status', ProductStatus::Active)])
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $brand): array => [
                'id' => $brand->getKey(),
                'name' => $brand->name,
                'slug' => $brand->slug,
                'logo_path' => $brand->logo_path,
                'products_count' => $brand->active_products_count,
            ]);

        return response()->json(['data' => $brands]);
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::query()
            ->active()
            ->with(['category:id,name,slug', 'brand:id,name,slug', 'images']);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function (Builder $sub) use ($search): void {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%");
            });
        }

        if ($categorySlug = trim((string) $request->query('category', ''))) {
            $query->whereHas('category', fn (Builder $sub) => $sub->where('slug', $categorySlug)->where('is_active', true));
        }

        if ($brandSlug = trim((string) $request->query('brand', ''))) {
            $query->whereHas('brand', fn (Builder $sub) => $sub->where('slug', $brandSlug)->where('is_active', true));
        }

        if ($request->boolean('featured')) {
            $query->featured();
        }

        if ($request->boolean('in_stock')) {
            $query->where('stock_status', StockStatus::InStock)->where('stock_quantity', '>', 0);
        }

        if (is_numeric($request->query('min_price'))) {
            $min = (float) $request->query('min_price');
            $query->whereRaw('COALESCE(NULLIF(discount_price, 0), regular_price) >= ?', [$min]);
        }

        if (is_numeric($request->query('max_price'))) {
            $max = (float) $request->query('max_price');
            $query->whereRaw('COALESCE(NULLIF(discount_price, 0), regular_price) <= ?', [$max]);
        }

        $sort = (string) $request->query('sort', 'featured');
        match ($sort) {
            'price_asc' => $query->orderByRaw('COALESCE(NULLIF(discount_price, 0), regular_price) ASC'),
            'price_desc' => $query->orderByRaw('COALESCE(NULLIF(discount_price, 0), regular_price) DESC'),
            'newest' => $query->latest('id'),
            default => $query->orderByDesc('is_featured')->latest('id'),
        };

        $perPage = max(1, min(48, (int) $request->query('per_page', 12)));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Product $product): array => $this->formatProductSummary($product))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $product = Product::query()
            ->active()
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'images',
                'specificationValues.definition.group',
            ])
            ->where('slug', $slug)
            ->firstOrFail();

        $related = Product::query()
            ->active()
            ->with(['category:id,name,slug', 'brand:id,name,slug', 'images'])
            ->where('id', '!=', $product->getKey())
            ->where('category_id', $product->category_id)
            ->orderByDesc('is_featured')
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(fn (Product $item): array => $this->formatProductSummary($item))
            ->values();

        $specifications = $product->specificationValues
            ->sortBy(fn ($val) => $val->definition?->sort_order ?? 0)
            ->map(fn ($val): array => [
                'group' => $val->definition?->group?->name ?? 'General',
                'name' => $val->definition?->name ?? '',
                'value' => $val->value,
                'unit' => $val->definition?->unit,
            ])
            ->filter(fn (array $spec): bool => $spec['name'] !== '' && $spec['value'] !== '')
            ->values();

        return response()->json([
            'data' => [
                ...$this->formatProductSummary($product),
                'description' => $product->description,
                'images' => $product->images->map(fn ($image): array => [
                    'id' => $image->getKey(),
                    'image_path' => $image->image_path,
                    'alt_text' => $image->alt_text ?: $product->name,
                    'is_primary' => $image->is_primary,
                ])->values(),
                'specifications' => $specifications,
                'related_products' => $related,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProductSummary(Product $product): array
    {
        $primaryImage = $product->images->first();

        return [
            'id' => $product->getKey(),
            'name' => $product->name,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'short_description' => $product->short_description,
            'regular_price' => (string) $product->regular_price,
            'discount_price' => $product->hasDiscount() ? (string) $product->discount_price : null,
            'effective_price' => $product->effectivePrice(),
            'discount_percentage' => $product->discountPercentage(),
            'stock_quantity' => $product->stock_quantity,
            'stock_status' => $product->stock_status->value,
            'is_in_stock' => $product->isOrderable(1),
            'is_featured' => $product->is_featured,
            'image_path' => $primaryImage?->image_path,
            'category' => $product->category ? [
                'id' => $product->category->getKey(),
                'name' => $product->category->name,
                'slug' => $product->category->slug,
            ] : null,
            'brand' => $product->brand ? [
                'id' => $product->brand->getKey(),
                'name' => $product->brand->name,
                'slug' => $product->brand->slug,
            ] : null,
        ];
    }
}
