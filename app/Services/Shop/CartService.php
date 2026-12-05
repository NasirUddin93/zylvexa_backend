<?php

namespace App\Services\Shop;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function resolveCart(?User $customer, ?string $guestToken, bool $createIfMissing = false): ?Cart
    {
        if ($customer !== null) {
            $cart = Cart::query()->where('user_id', $customer->getKey())->first();
            if ($cart === null && $createIfMissing) {
                $cart = Cart::query()->create(['user_id' => $customer->getKey()]);
            }

            return $cart;
        }

        if ($guestToken !== null && $guestToken !== '') {
            $cart = Cart::query()->where('guest_token', $guestToken)->first();
            if ($cart === null && $createIfMissing) {
                $cart = Cart::query()->create([
                    'guest_token' => $guestToken,
                    'expires_at' => now()->addDays(30),
                ]);
            }

            return $cart;
        }

        return null;
    }

    public function addItem(Cart $cart, Product $product, int $quantity): Cart
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => ['Quantity must be at least 1.']]);
        }

        if ($product->status !== ProductStatus::Active) {
            throw ValidationException::withMessages(['product_id' => ['This product is currently unavailable.']]);
        }

        if ($product->stock_status !== StockStatus::InStock || $product->stock_quantity < 1) {
            throw ValidationException::withMessages(['product_id' => ['This product is currently out of stock.']]);
        }

        $existing = $cart->items()->where('product_id', $product->getKey())->first();
        $targetQuantity = ($existing?->quantity ?? 0) + $quantity;

        if ($targetQuantity > $product->stock_quantity) {
            throw ValidationException::withMessages([
                'quantity' => ["Only {$product->stock_quantity} unit(s) available in stock."],
            ]);
        }

        if ($existing !== null) {
            $existing->update(['quantity' => $targetQuantity]);
        } else {
            $cart->items()->create([
                'product_id' => $product->getKey(),
                'quantity' => $targetQuantity,
            ]);
        }

        return $cart->refresh();
    }

    public function updateItemQuantity(Cart $cart, int $productId, int $quantity): Cart
    {
        $item = $cart->items()->where('product_id', $productId)->first();
        if ($item === null) {
            throw ValidationException::withMessages(['product_id' => ['Item was not found in your cart.']]);
        }

        if ($quantity <= 0) {
            $item->delete();

            return $cart->refresh();
        }

        $product = Product::query()->findOrFail($productId);
        if (! $product->isOrderable($quantity)) {
            throw ValidationException::withMessages([
                'quantity' => ["Only {$product->stock_quantity} unit(s) available in stock."],
            ]);
        }

        $item->update(['quantity' => $quantity]);

        return $cart->refresh();
    }

    public function removeItem(Cart $cart, int $productId): Cart
    {
        $cart->items()->where('product_id', $productId)->delete();

        return $cart->refresh();
    }

    public function mergeGuestCartIntoCustomer(User $customer, ?string $guestToken): void
    {
        if ($guestToken === null || $guestToken === '') {
            return;
        }

        DB::transaction(function () use ($customer, $guestToken): void {
            $guestCart = Cart::query()->with('items.product')->where('guest_token', $guestToken)->first();
            if ($guestCart === null) {
                return;
            }

            if ($guestCart->items->isEmpty()) {
                $guestCart->delete();

                return;
            }

            $customerCart = Cart::query()->firstOrCreate(['user_id' => $customer->getKey()]);

            foreach ($guestCart->items as $guestItem) {
                $product = $guestItem->product;
                if ($product === null || $product->status !== ProductStatus::Active || $product->stock_quantity < 1) {
                    continue;
                }

                $customerItem = CartItem::query()
                    ->where('cart_id', $customerCart->getKey())
                    ->where('product_id', $product->getKey())
                    ->first();

                $mergedQty = min(
                    ($customerItem?->quantity ?? 0) + $guestItem->quantity,
                    $product->stock_quantity,
                );

                if ($mergedQty < 1) {
                    continue;
                }

                if ($customerItem !== null) {
                    $customerItem->update(['quantity' => $mergedQty]);
                } else {
                    $customerCart->items()->create([
                        'product_id' => $product->getKey(),
                        'quantity' => $mergedQty,
                    ]);
                }
            }

            $guestCart->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function summarize(?Cart $cart): array
    {
        if ($cart === null) {
            return [
                'items' => [],
                'total_quantity' => 0,
                'regular_subtotal' => '0.00',
                'discount_total' => '0.00',
                'subtotal' => '0.00',
                'payable_total' => '0.00',
                'has_stock_issues' => false,
            ];
        }

        $cart->loadMissing(['items.product.images', 'items.product.category', 'items.product.brand']);

        $items = [];
        $totalQty = 0;
        $regularSubtotal = 0.0;
        $effectiveSubtotal = 0.0;
        $hasStockIssues = false;

        foreach ($cart->items as $item) {
            $product = $item->product;
            if ($product === null) {
                continue;
            }

            $regularUnit = (float) $product->regular_price;
            $effectiveUnit = (float) $product->effectivePrice();
            $lineRegular = $regularUnit * $item->quantity;
            $lineTotal = $effectiveUnit * $item->quantity;
            $inStock = $product->isOrderable($item->quantity);

            if (! $inStock) {
                $hasStockIssues = true;
            }

            $totalQty += $item->quantity;
            $regularSubtotal += $lineRegular;
            $effectiveSubtotal += $lineTotal;

            $primaryImage = $product->images->first();

            $items[] = [
                'id' => $item->getKey(),
                'product_id' => $product->getKey(),
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku,
                'image_path' => $primaryImage?->image_path,
                'quantity' => $item->quantity,
                'stock_quantity' => $product->stock_quantity,
                'stock_status' => $product->stock_status->value,
                'is_available' => $inStock,
                'regular_price' => number_format($regularUnit, 2, '.', ''),
                'unit_price' => number_format($effectiveUnit, 2, '.', ''),
                'line_discount' => number_format(max(0, $lineRegular - $lineTotal), 2, '.', ''),
                'line_total' => number_format($lineTotal, 2, '.', ''),
            ];
        }

        $discountTotal = max(0, $regularSubtotal - $effectiveSubtotal);

        return [
            'items' => $items,
            'total_quantity' => $totalQty,
            'regular_subtotal' => number_format($regularSubtotal, 2, '.', ''),
            'discount_total' => number_format($discountTotal, 2, '.', ''),
            'subtotal' => number_format($effectiveSubtotal, 2, '.', ''),
            'payable_total' => number_format($effectiveSubtotal, 2, '.', ''),
            'has_stock_issues' => $hasStockIssues,
        ];
    }
}
