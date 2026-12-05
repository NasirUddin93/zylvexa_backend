<?php

namespace App\Services\Shop;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Models\Cart;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ShippingZone;
use App\Models\ShopSetting;
use App\Models\User;
use App\Notifications\Shop\AdminNewOrderNotification;
use App\Notifications\Shop\OrderPlacedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class OrderCheckoutService
{
    public function __construct(private readonly CartService $cartService) {}

    /**
     * Server-side checkout summary calculation (never trusts client totals).
     *
     * @return array<string, mixed>
     */
    public function preview(Cart $cart, ?int $shippingZoneId): array
    {
        $summary = $this->cartService->summarize($cart);
        $settings = ShopSetting::current();

        $shippingCharge = 0.0;
        $zoneName = null;

        if ($shippingZoneId !== null) {
            $zone = ShippingZone::query()->active()->find($shippingZoneId);
            if ($zone === null) {
                throw ValidationException::withMessages(['shipping_zone_id' => ['Selected shipping zone is not available.']]);
            }

            $globalThreshold = $settings->free_shipping_threshold !== null ? (float) $settings->free_shipping_threshold : null;
            $shippingCharge = $zone->calculateChargeForSubtotal((float) $summary['subtotal'], $globalThreshold);
            $zoneName = $zone->name;
        }

        $total = (float) $summary['subtotal'] + $shippingCharge;

        return [
            ...$summary,
            'shipping_zone_id' => $shippingZoneId,
            'shipping_zone_name' => $zoneName,
            'shipping_amount' => number_format($shippingCharge, 2, '.', ''),
            'total_amount' => number_format($total, 2, '.', ''),
        ];
    }

    /**
     * Place an order in Pending state without deducting stock (stock is deducted on admin confirmation).
     *
     * @param  array<string, mixed>  $payload
     */
    public function placeOrder(User $customer, Cart $cart, array $payload): Order
    {
        $idempotencyKey = (string) $payload['idempotency_key'];

        $existing = Order::query()
            ->where('user_id', $customer->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing->load(['items', 'payment', 'statusHistory']);
        }

        $order = DB::transaction(function () use ($customer, $cart, $payload, $idempotencyKey): Order {
            $duplicate = Order::query()
                ->where('user_id', $customer->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($duplicate !== null) {
                return $duplicate;
            }

            $cart->load(['items.product']);

            if ($cart->items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => ['Your shopping cart is empty.']]);
            }

            $zone = ShippingZone::query()->active()->find($payload['shipping_zone_id']);
            if ($zone === null) {
                throw ValidationException::withMessages(['shipping_zone_id' => ['Selected delivery zone is unavailable.']]);
            }

            $paymentMethod = PaymentMethod::query()->active()->find($payload['payment_method_id']);
            if ($paymentMethod === null) {
                throw ValidationException::withMessages(['payment_method_id' => ['Selected payment method is unavailable.']]);
            }

            $regularSubtotal = 0.0;
            $effectiveSubtotal = 0.0;
            $linePayloads = [];

            foreach ($cart->items as $cartItem) {
                $product = $cartItem->product;
                if ($product === null || $product->status !== ProductStatus::Active) {
                    throw ValidationException::withMessages([
                        'cart' => ['One or more items in your cart are no longer available.'],
                    ]);
                }

                if ($product->stock_status !== StockStatus::InStock || $product->stock_quantity < $cartItem->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => ["{$product->name} does not have enough stock (available: {$product->stock_quantity})."],
                    ]);
                }

                $regularUnit = (float) $product->regular_price;
                $unitPrice = (float) $product->effectivePrice();
                $lineRegular = $regularUnit * $cartItem->quantity;
                $lineTotal = $unitPrice * $cartItem->quantity;
                $lineDiscount = max(0, $lineRegular - $lineTotal);

                $regularSubtotal += $lineRegular;
                $effectiveSubtotal += $lineTotal;

                $linePayloads[] = [
                    'product_id' => $product->getKey(),
                    'product_name' => $product->name,
                    'product_slug' => $product->slug,
                    'sku' => $product->sku,
                    'quantity' => $cartItem->quantity,
                    'regular_unit_price' => number_format($regularUnit, 2, '.', ''),
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'line_discount' => number_format($lineDiscount, 2, '.', ''),
                    'line_total' => number_format($lineTotal, 2, '.', ''),
                ];
            }

            $settings = ShopSetting::current();
            $globalThreshold = $settings->free_shipping_threshold !== null ? (float) $settings->free_shipping_threshold : null;
            $shippingCharge = $zone->calculateChargeForSubtotal($effectiveSubtotal, $globalThreshold);
            $discountAmount = max(0, $regularSubtotal - $effectiveSubtotal);
            $totalAmount = $effectiveSubtotal + $shippingCharge;

            $initialPaymentStatus = $paymentMethod->requires_verification
                ? PaymentStatus::PendingVerification
                : PaymentStatus::Unpaid;

            $order = Order::query()->create([
                'order_number' => Order::generateOrderNumber($settings->order_number_prefix),
                'user_id' => $customer->getKey(),
                'idempotency_key' => $idempotencyKey,
                'status' => OrderStatus::Pending,
                'customer_name' => $payload['customer_name'],
                'customer_email' => $payload['customer_email'],
                'customer_phone' => $payload['customer_phone'],
                'delivery_address' => $payload['delivery_address'],
                'city' => $payload['city'],
                'district' => $payload['district'],
                'shipping_zone_id' => $zone->getKey(),
                'shipping_zone_name' => $zone->name,
                'order_notes' => $payload['order_notes'] ?? null,
                'subtotal_amount' => number_format($effectiveSubtotal, 2, '.', ''),
                'discount_amount' => number_format($discountAmount, 2, '.', ''),
                'shipping_amount' => number_format($shippingCharge, 2, '.', ''),
                'shipping_overridden' => false,
                'total_amount' => number_format($totalAmount, 2, '.', ''),
                'payment_method_id' => $paymentMethod->getKey(),
                'payment_method_code' => $paymentMethod->code,
                'payment_method_name' => $paymentMethod->name,
                'payment_status' => $initialPaymentStatus,
            ]);

            $order->items()->createMany($linePayloads);

            $order->payment()->create([
                'payment_method_code' => $paymentMethod->code,
                'amount' => number_format($totalAmount, 2, '.', ''),
                'status' => $initialPaymentStatus,
                'transaction_reference' => $payload['transaction_reference'] ?? null,
            ]);

            $order->statusHistory()->create([
                'from_status' => null,
                'to_status' => OrderStatus::Pending,
                'changed_by' => $customer->getKey(),
                'note' => 'Order placed by customer.',
                'created_at' => now(),
            ]);

            $cart->items()->delete();

            DB::afterCommit(function () use ($order, $settings): void {
                Notification::route('mail', [$order->customer_email => $order->customer_name])
                    ->notify(new OrderPlacedNotification($order));

                $adminRecipients = $settings->notificationRecipients();
                if ($adminRecipients !== []) {
                    Notification::route('mail', $adminRecipients)
                        ->notify(new AdminNewOrderNotification($order));
                }
            });

            return $order;
        });

        return $order->load(['items', 'payment', 'statusHistory']);
    }
}
