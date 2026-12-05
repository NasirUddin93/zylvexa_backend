<?php

namespace App\Services\Shop;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Shop\OrderCancelledNotification;
use App\Notifications\Shop\OrderConfirmedNotification;
use App\Notifications\Shop\OrderStatusChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

class OrderInventoryService
{
    /**
     * Atomically confirm an order and deduct inventory using row-level locking.
     */
    public function confirm(Order $order, User $actor, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== OrderStatus::Pending) {
                throw new RuntimeException("Order {$lockedOrder->order_number} cannot be confirmed from {$lockedOrder->status->getLabel()} status.");
            }

            if ($lockedOrder->stock_deducted_at !== null) {
                throw new RuntimeException("Inventory has already been deducted for order {$lockedOrder->order_number}.");
            }

            $productIds = $lockedOrder->items
                ->pluck('product_id')
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();

            if (count($productIds) !== $lockedOrder->items->pluck('product_id')->filter()->unique()->count()) {
                throw new RuntimeException('Order contains unmapped products.');
            }

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($lockedOrder->items as $item) {
                if ($item->product_id === null || ! $products->has($item->product_id)) {
                    throw new RuntimeException("Product \"{$item->product_name}\" (SKU: {$item->sku}) no longer exists.");
                }

                /** @var Product $product */
                $product = $products->get($item->product_id);

                if ($product->status !== ProductStatus::Active) {
                    throw new RuntimeException("Product \"{$product->name}\" is not active.");
                }

                if ($product->stock_quantity < $item->quantity) {
                    throw new RuntimeException(
                        "Insufficient stock for \"{$product->name}\" (SKU: {$product->sku}). Requested {$item->quantity}, available {$product->stock_quantity}.",
                    );
                }
            }

            foreach ($lockedOrder->items as $item) {
                /** @var Product $product */
                $product = $products->get($item->product_id);
                $before = $product->stock_quantity;
                $after = $before - $item->quantity;

                $product->forceFill([
                    'stock_quantity' => $after,
                    'stock_status' => $after > 0 ? StockStatus::InStock : StockStatus::OutOfStock,
                ])->save();

                InventoryTransaction::query()->create([
                    'product_id' => $product->getKey(),
                    'order_id' => $lockedOrder->getKey(),
                    'user_id' => $actor->getKey(),
                    'type' => InventoryTransactionType::Deduction,
                    'quantity' => -$item->quantity,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'note' => "Order {$lockedOrder->order_number} confirmed",
                    'created_at' => now(),
                ]);
            }

            $lockedOrder->forceFill([
                'status' => OrderStatus::Confirmed,
                'confirmed_at' => now(),
                'stock_deducted_at' => now(),
            ])->save();

            $lockedOrder->statusHistory()->create([
                'from_status' => OrderStatus::Pending,
                'to_status' => OrderStatus::Confirmed,
                'changed_by' => $actor->getKey(),
                'note' => $note ?: 'Order confirmed and stock deducted.',
                'created_at' => now(),
            ]);

            DB::afterCommit(function () use ($lockedOrder): void {
                Notification::route('mail', [$lockedOrder->customer_email => $lockedOrder->customer_name])
                    ->notify(new OrderConfirmedNotification($lockedOrder));
            });

            return $lockedOrder->refresh();
        });
    }

    /**
     * Transition a confirmed/processing/shipped order to the next fulfillment status.
     */
    public function transition(Order $order, OrderStatus $nextStatus, User $actor, ?string $note = null): Order
    {
        if ($nextStatus === OrderStatus::Confirmed) {
            return $this->confirm($order, $actor, $note);
        }

        if ($nextStatus === OrderStatus::Cancelled) {
            return $this->cancel($order, $actor, $note);
        }

        return DB::transaction(function () use ($order, $nextStatus, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $lockedOrder->status;

            if (! $from->canTransitionTo($nextStatus)) {
                throw new RuntimeException("Cannot transition order {$lockedOrder->order_number} from {$from->getLabel()} to {$nextStatus->getLabel()}.");
            }

            $updates = ['status' => $nextStatus];
            if ($nextStatus === OrderStatus::Shipped) {
                $updates['shipped_at'] = now();
            } elseif ($nextStatus === OrderStatus::Delivered) {
                $updates['delivered_at'] = now();
            }

            $lockedOrder->forceFill($updates)->save();

            $lockedOrder->statusHistory()->create([
                'from_status' => $from,
                'to_status' => $nextStatus,
                'changed_by' => $actor->getKey(),
                'note' => $note,
                'created_at' => now(),
            ]);

            DB::afterCommit(function () use ($lockedOrder): void {
                Notification::route('mail', [$lockedOrder->customer_email => $lockedOrder->customer_name])
                    ->notify(new OrderStatusChangedNotification($lockedOrder));
            });

            return $lockedOrder->refresh();
        });
    }

    /**
     * Cancel an order and restore previously deducted inventory if applicable.
     */
    public function cancel(Order $order, User $actor, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $from = $lockedOrder->status;
            if (! $from->canTransitionTo(OrderStatus::Cancelled)) {
                throw new RuntimeException("Order {$lockedOrder->order_number} cannot be cancelled from {$from->getLabel()} status.");
            }

            $shouldRestore = $lockedOrder->stock_deducted_at !== null && $lockedOrder->stock_restored_at === null;

            if ($shouldRestore) {
                $productIds = $lockedOrder->items
                    ->pluck('product_id')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                $products = Product::query()
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($lockedOrder->items as $item) {
                    if ($item->product_id === null || ! $products->has($item->product_id)) {
                        continue;
                    }

                    /** @var Product $product */
                    $product = $products->get($item->product_id);
                    $before = $product->stock_quantity;
                    $after = $before + $item->quantity;

                    $product->forceFill([
                        'stock_quantity' => $after,
                        'stock_status' => $after > 0 ? StockStatus::InStock : StockStatus::OutOfStock,
                    ])->save();

                    InventoryTransaction::query()->create([
                        'product_id' => $product->getKey(),
                        'order_id' => $lockedOrder->getKey(),
                        'user_id' => $actor->getKey(),
                        'type' => InventoryTransactionType::Restoration,
                        'quantity' => $item->quantity,
                        'stock_before' => $before,
                        'stock_after' => $after,
                        'note' => "Order {$lockedOrder->order_number} cancelled — stock restored",
                        'created_at' => now(),
                    ]);
                }
            }

            $lockedOrder->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'stock_restored_at' => $shouldRestore ? now() : $lockedOrder->stock_restored_at,
            ])->save();

            $lockedOrder->statusHistory()->create([
                'from_status' => $from,
                'to_status' => OrderStatus::Cancelled,
                'changed_by' => $actor->getKey(),
                'note' => $reason ?: 'Order cancelled.',
                'created_at' => now(),
            ]);

            DB::afterCommit(function () use ($lockedOrder): void {
                Notification::route('mail', [$lockedOrder->customer_email => $lockedOrder->customer_name])
                    ->notify(new OrderCancelledNotification($lockedOrder));
            });

            return $lockedOrder->refresh();
        });
    }

    public function adjustProductStock(Product $product, int $newQuantity, User $actor, string $note = 'Manual stock adjustment'): Product
    {
        if ($newQuantity < 0) {
            throw new RuntimeException('Stock quantity cannot be negative.');
        }

        return DB::transaction(function () use ($product, $newQuantity, $actor, $note): Product {
            /** @var Product $lockedProduct */
            $lockedProduct = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $before = $lockedProduct->stock_quantity;
            $delta = $newQuantity - $before;

            if ($delta === 0) {
                return $lockedProduct;
            }

            $lockedProduct->forceFill([
                'stock_quantity' => $newQuantity,
                'stock_status' => $newQuantity > 0 ? StockStatus::InStock : StockStatus::OutOfStock,
            ])->save();

            InventoryTransaction::query()->create([
                'product_id' => $lockedProduct->getKey(),
                'user_id' => $actor->getKey(),
                'type' => InventoryTransactionType::Adjustment,
                'quantity' => $delta,
                'stock_before' => $before,
                'stock_after' => $newQuantity,
                'note' => $note,
                'created_at' => now(),
            ]);

            return $lockedProduct->refresh();
        });
    }
}
