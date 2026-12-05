<?php

namespace Tests\Feature\Shop;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Models\CustomerToken;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\Shop\CartService;
use App\Services\Shop\OrderCheckoutService;
use App\Services\Shop\OrderInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class ShopCheckoutAndInventoryTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'test-frontend-key';

    protected function setUp(): void
    {
        parent::setUp();

        config(['inquiries.api_key' => self::API_KEY]);
        ShopSetting::current()->update(['is_enabled' => true]);
        Notification::fake();
    }

    public function test_checkout_prevents_duplicates_uses_server_prices_and_deducts_stock_only_on_confirm(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $customer = User::factory()->create(['is_admin' => false, 'phone' => '+8801700000001']);
        $otherCustomer = User::factory()->create(['is_admin' => false, 'phone' => '+8801700000002']);

        [$rawToken] = CustomerToken::issueFor($customer);
        [$otherRawToken] = CustomerToken::issueFor($otherCustomer);

        $product = Product::factory()->create([
            'regular_price' => 10000,
            'discount_price' => 9000,
            'stock_quantity' => 5,
        ]);

        $zone = ShippingZone::query()->create([
            'code' => 'inside_dhaka',
            'name' => 'Inside Dhaka',
            'charge' => 80,
            'is_active' => true,
        ]);
        $cod = PaymentMethod::query()->create([
            'code' => 'cod',
            'name' => 'Cash on Delivery',
            'is_active' => true,
            'requires_verification' => false,
        ]);

        $cart = app(CartService::class)->resolveCart($customer, null, true);
        app(CartService::class)->addItem($cart, $product, 2);

        $headers = [
            'Authorization' => 'Bearer '.self::API_KEY,
            'X-Customer-Token' => $rawToken,
        ];

        $payload = [
            'customer_name' => 'Rahim Buyer',
            'customer_email' => 'rahim@example.com',
            'customer_phone' => '+8801700000001',
            'delivery_address' => 'House 12, Road 4, Uttara',
            'city' => 'Dhaka',
            'district' => 'Dhaka',
            'shipping_zone_id' => $zone->getKey(),
            'payment_method_id' => $cod->getKey(),
            'idempotency_key' => 'order-attempt-001',
            // Attempt client tampering (must be ignored by server):
            'total_amount' => 1.00,
        ];

        $response = $this->postJson(route('api.v1.shop.checkout.orders'), $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.subtotal_amount', '18000.00')
            ->assertJsonPath('data.shipping_amount', '80.00')
            ->assertJsonPath('data.total_amount', '18080.00');

        $orderNumber = $response->json('data.order_number');
        $order = Order::query()->where('order_number', $orderNumber)->sole();

        // Stock must NOT be deducted while order is Pending.
        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertNull($order->stock_deducted_at);

        // Duplicate submission with same idempotency_key returns same order without duplicating.
        $this->postJson(route('api.v1.shop.checkout.orders'), $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.order_number', $orderNumber);
        $this->assertDatabaseCount('orders', 1);

        // Customer ownership enforced.
        $this->getJson(route('api.v1.shop.account.orders.show', $orderNumber), [
            'Authorization' => 'Bearer '.self::API_KEY,
            'X-Customer-Token' => $otherRawToken,
        ])->assertNotFound();

        // Admin confirms order -> stock is deducted atomically once.
        $inventoryService = app(OrderInventoryService::class);
        $confirmed = $inventoryService->confirm($order, $admin);

        $this->assertSame(OrderStatus::Confirmed, $confirmed->status);
        $this->assertNotNull($confirmed->stock_deducted_at);
        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'product_id' => $product->getKey(),
            'order_id' => $order->getKey(),
            'type' => InventoryTransactionType::Deduction->value,
            'quantity' => -2,
            'stock_before' => 5,
            'stock_after' => 3,
        ]);

        // Double confirmation is rejected without deducting stock again.
        $this->expectException(RuntimeException::class);
        try {
            $inventoryService->confirm($confirmed, $admin);
        } finally {
            $this->assertSame(3, $product->fresh()->stock_quantity);

            // Cancelling a confirmed order restores stock once.
            $cancelled = $inventoryService->cancel($confirmed, $admin, 'Customer changed mind');
            $this->assertSame(OrderStatus::Cancelled, $cancelled->status);
            $this->assertNotNull($cancelled->stock_restored_at);
            $this->assertSame(5, $product->fresh()->stock_quantity);
            $this->assertDatabaseHas('inventory_transactions', [
                'product_id' => $product->getKey(),
                'order_id' => $order->getKey(),
                'type' => InventoryTransactionType::Restoration->value,
                'quantity' => 2,
                'stock_before' => 3,
                'stock_after' => 5,
            ]);
        }
    }

    public function test_confirming_order_fails_cleanly_when_available_stock_is_insufficient(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $customer = User::factory()->create(['is_admin' => false]);
        $product = Product::factory()->create(['stock_quantity' => 3]);

        $zone = ShippingZone::query()->create(['code' => 'inside_dhaka', 'name' => 'Inside Dhaka', 'charge' => 80, 'is_active' => true]);
        $cod = PaymentMethod::query()->create(['code' => 'cod', 'name' => 'Cash on Delivery', 'is_active' => true]);

        $cart = app(CartService::class)->resolveCart($customer, null, true);
        app(CartService::class)->addItem($cart, $product, 2);

        $order = app(OrderCheckoutService::class)->placeOrder($customer, $cart, [
            'customer_name' => 'Buyer',
            'customer_email' => 'buyer@example.com',
            'customer_phone' => '+8801700000010',
            'delivery_address' => 'Dhaka',
            'city' => 'Dhaka',
            'district' => 'Dhaka',
            'shipping_zone_id' => $zone->getKey(),
            'payment_method_id' => $cod->getKey(),
            'idempotency_key' => 'insufficient-check-1',
        ]);

        // Another order consumed stock in the meantime.
        $product->update(['stock_quantity' => 1]);

        try {
            app(OrderInventoryService::class)->confirm($order, $admin);
            $this->fail('Expected insufficient stock exception.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Insufficient stock', $exception->getMessage());
        }

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_transactions', 0);
    }
}
