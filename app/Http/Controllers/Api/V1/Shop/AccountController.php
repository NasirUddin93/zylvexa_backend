<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\ShopSetting;
use App\Models\User;
use App\Notifications\Shop\AdminCancellationRequestedNotification;
use App\Services\Shop\OrderInventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function __construct(private readonly OrderInventoryService $inventoryService) {}

    public function orders(Request $request): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');

        $orders = Order::query()
            ->where('user_id', $customer->getKey())
            ->withCount('items')
            ->latest('id')
            ->paginate(10);

        return response()->json([
            'data' => $orders->getCollection()->map(fn (Order $order): array => [
                'id' => $order->getKey(),
                'order_number' => $order->order_number,
                'status' => $order->status->value,
                'status_label' => $order->status->getLabel(),
                'payment_status' => $order->payment_status->value,
                'payment_status_label' => $order->payment_status->getLabel(),
                'payment_method_name' => $order->payment_method_name,
                'total_amount' => (string) $order->total_amount,
                'items_count' => $order->items_count,
                'created_at' => $order->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function orderDetail(Request $request, string $orderNumber): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');

        $order = Order::query()
            ->where('user_id', $customer->getKey())
            ->where('order_number', $orderNumber)
            ->with(['items', 'payment', 'statusHistory'])
            ->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $order->getKey(),
                'order_number' => $order->order_number,
                'status' => $order->status->value,
                'status_label' => $order->status->getLabel(),
                'payment_status' => $order->payment_status->value,
                'payment_status_label' => $order->payment_status->getLabel(),
                'payment_method_code' => $order->payment_method_code,
                'payment_method_name' => $order->payment_method_name,
                'transaction_reference' => $order->payment?->transaction_reference,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'delivery_address' => $order->delivery_address,
                'city' => $order->city,
                'district' => $order->district,
                'shipping_zone_name' => $order->shipping_zone_name,
                'order_notes' => $order->order_notes,
                'subtotal_amount' => (string) $order->subtotal_amount,
                'discount_amount' => (string) $order->discount_amount,
                'shipping_amount' => (string) $order->shipping_amount,
                'total_amount' => (string) $order->total_amount,
                'cancellation_reason' => $order->cancellation_reason,
                'can_cancel' => $order->status === OrderStatus::Pending,
                'can_request_cancellation' => in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true),
                'created_at' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item): array => [
                    'product_name' => $item->product_name,
                    'product_slug' => $item->product_slug,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'regular_unit_price' => (string) $item->regular_unit_price,
                    'unit_price' => (string) $item->unit_price,
                    'line_discount' => (string) $item->line_discount,
                    'line_total' => (string) $item->line_total,
                ])->values(),
                'status_history' => $order->statusHistory->map(fn ($entry): array => [
                    'from_status' => $entry->from_status?->value,
                    'to_status' => $entry->to_status->value,
                    'to_status_label' => $entry->to_status->getLabel(),
                    'note' => $entry->note,
                    'created_at' => $entry->created_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    public function cancelOrder(Request $request, string $orderNumber): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::query()
            ->where('user_id', $customer->getKey())
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $reason = $validated['reason'] ?? 'Cancelled by customer.';

        if ($order->status === OrderStatus::Pending) {
            $cancelled = $this->inventoryService->cancel($order, $customer, $reason);

            $recipients = ShopSetting::current()->notificationRecipients();
            if ($recipients !== []) {
                Notification::route('mail', $recipients)
                    ->notify(new AdminCancellationRequestedNotification($cancelled, $reason));
            }

            return response()->json([
                'data' => [
                    'cancelled' => true,
                    'status' => $cancelled->status->value,
                    'message' => 'Your order has been cancelled.',
                ],
            ]);
        }

        if (in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)) {
            $recipients = ShopSetting::current()->notificationRecipients();
            if ($recipients !== []) {
                Notification::route('mail', $recipients)
                    ->notify(new AdminCancellationRequestedNotification($order, $reason));
            }

            return response()->json([
                'data' => [
                    'cancelled' => false,
                    'status' => $order->status->value,
                    'message' => 'Your cancellation request has been sent to our team for review.',
                ],
            ]);
        }

        return response()->json([
            'message' => 'This order can no longer be cancelled.',
        ], 422);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($customer->getKey())],
            'phone' => ['required', 'string', 'min:7', 'max:30', Rule::unique('users', 'phone')->ignore($customer->getKey())],
        ]);

        $customer->update([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
        ]);

        return response()->json([
            'data' => [
                'id' => $customer->getKey(),
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ],
        ]);
    }

    public function addresses(Request $request): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');

        return response()->json([
            'data' => $customer->addresses()->orderByDesc('is_default')->latest('id')->get(),
        ]);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $validated = $this->validateAddress($request);

        if ($validated['is_default'] ?? false) {
            $customer->addresses()->update(['is_default' => false]);
        }

        $address = $customer->addresses()->create($validated);

        return response()->json(['data' => $address], 201);
    }

    public function updateAddress(Request $request, int $addressId): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $address = CustomerAddress::query()->where('user_id', $customer->getKey())->findOrFail($addressId);
        $validated = $this->validateAddress($request);

        if ($validated['is_default'] ?? false) {
            $customer->addresses()->where('id', '!=', $address->getKey())->update(['is_default' => false]);
        }

        $address->update($validated);

        return response()->json(['data' => $address->refresh()]);
    }

    public function deleteAddress(Request $request, int $addressId): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');
        $address = CustomerAddress::query()->where('user_id', $customer->getKey())->findOrFail($addressId);
        $address->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAddress(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'address_line' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'shipping_zone_id' => ['nullable', 'integer', 'exists:shipping_zones,id'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
    }
}
