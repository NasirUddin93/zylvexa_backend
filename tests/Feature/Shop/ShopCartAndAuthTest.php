<?php

namespace Tests\Feature\Shop;

use App\Models\Product;
use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopCartAndAuthTest extends TestCase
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

    public function test_guest_cart_validates_stock_and_merges_on_login(): void
    {
        $inStock = Product::factory()->create(['regular_price' => 5000, 'discount_price' => 4500, 'stock_quantity' => 4]);
        $outOfStock = Product::factory()->outOfStock()->create();
        $guestToken = (string) Str::uuid();

        $headers = [
            'Authorization' => 'Bearer '.self::API_KEY,
            'X-Cart-Token' => $guestToken,
        ];

        $this->postJson(route('api.v1.shop.cart.items.add'), [
            'product_id' => $outOfStock->getKey(),
            'quantity' => 1,
        ], $headers)->assertUnprocessable();

        $this->postJson(route('api.v1.shop.cart.items.add'), [
            'product_id' => $inStock->getKey(),
            'quantity' => 2,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 2)
            ->assertJsonPath('data.subtotal', '9000.00')
            ->assertJsonPath('data.discount_total', '1000.00');

        $registerResponse = $this->postJson(route('api.v1.shop.auth.register'), [
            'name' => 'Karim Uddin',
            'email' => 'karim@example.com',
            'phone' => '+8801711000000',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ], $headers)->assertCreated();

        $customerToken = $registerResponse->json('data.token');
        $customer = User::query()->where('email', 'karim@example.com')->sole();
        $this->assertFalse($customer->is_admin);

        // Customer cannot access Filament admin panel.
        $this->actingAs($customer)->get('/admin')->assertForbidden();

        // Guest cart items merged into customer cart.
        $this->getJson(route('api.v1.shop.cart.show'), [
            'Authorization' => 'Bearer '.self::API_KEY,
            'X-Customer-Token' => $customerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 2)
            ->assertJsonPath('data.items.0.product_id', $inStock->getKey());

        // Customer can also log in using phone number.
        $this->postJson(route('api.v1.shop.auth.login'), [
            'login' => '+8801711000000',
            'password' => 'StrongPass123',
        ], ['Authorization' => 'Bearer '.self::API_KEY])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'karim@example.com');
    }
}
