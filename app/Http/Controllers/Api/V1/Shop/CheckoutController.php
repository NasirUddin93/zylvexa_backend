<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ShippingZone;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\Shop\CartService;
use App\Services\Shop\OrderCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly OrderCheckoutService $checkoutService,
    ) {}

    public function options(Request $request): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $cart = $this->cartService->resolveCart($customer, null, false);
        $settings = ShopSetting::current();

        $zones = ShippingZone::query()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (ShippingZone $zone): array => [
                'id' => $zone->getKey(),
                'code' => $zone->code,
                'name' => $zone->name,
                'charge' => (string) $zone->charge,
                'free_above_amount' => $zone->free_above_amount !== null ? (string) $zone->free_above_amount : null,
                'estimated_days' => $zone->estimated_days,
            ]);

        $paymentMethods = PaymentMethod::query()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PaymentMethod $method): array => [
                'id' => $method->getKey(),
                'code' => $method->code,
                'name' => $method->name,
                'description' => $method->description,
                'instructions' => $method->instructions,
                'requires_verification' => $method->requires_verification,
            ]);

        $addresses = $customer->addresses()->orderByDesc('is_default')->latest('id')->get();

        return response()->json([
            'data' => [
                'cart' => $this->cartService->summarize($cart),
                'currency_symbol' => $settings->currency_symbol,
                'free_shipping_threshold' => $settings->free_shipping_threshold !== null ? (string) $settings->free_shipping_threshold : null,
                'shipping_zones' => $zones,
                'payment_methods' => $paymentMethods,
                'addresses' => $addresses,
            ],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shipping_zone_id' => ['nullable', 'integer'],
        ]);

        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $cart = $this->cartService->resolveCart($customer, null, true);

        return response()->json([
            'data' => $this->checkoutService->preview(
                $cart,
                isset($validated['shipping_zone_id']) ? (int) $validated['shipping_zone_id'] : null,
            ),
        ]);
    }

    public function placeOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email:rfc', 'max:254'],
            'customer_phone' => ['required', 'string', 'min:7', 'max:30'],
            'delivery_address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'shipping_zone_id' => ['required', 'integer', 'exists:shipping_zones,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'order_notes' => ['nullable', 'string', 'max:1000'],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:64'],
        ]);

        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $cart = $this->cartService->resolveCart($customer, null, true);

        $order = $this->checkoutService->placeOrder($customer, $cart, $validated);

        return response()->json(['data' => $this->formatOrder($order)], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOrder(Order $order): array
    {
        return [
            'id' => $order->getKey(),
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'status_label' => $order->status->getLabel(),
            'payment_status' => $order->payment_status->value,
            'payment_status_label' => $order->payment_status->getLabel(),
            'payment_method_code' => $order->payment_method_code,
            'payment_method_name' => $order->payment_method_name,
            'subtotal_amount' => (string) $order->subtotal_amount,
            'discount_amount' => (string) $order->discount_amount,
            'shipping_amount' => (string) $order->shipping_amount,
            'total_amount' => (string) $order->total_amount,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_phone' => $order->customer_phone,
            'delivery_address' => $order->delivery_address,
            'city' => $order->city,
            'district' => $order->district,
            'shipping_zone_name' => $order->shipping_zone_name,
            'created_at' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'product_slug' => $item->product_slug,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'line_discount' => (string) $item->line_discount,
                'line_total' => (string) $item->line_total,
            ])->values(),
        ];
    }
}
