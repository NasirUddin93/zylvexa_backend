<?php

namespace Tests\Feature\Shop;

use App\Filament\Pages\ManageShopSettings;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShopModuleToggleTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'test-frontend-key';

    protected function setUp(): void
    {
        parent::setUp();

        config(['inquiries.api_key' => self::API_KEY]);
    }

    public function test_shop_is_disabled_by_default_and_blocks_public_endpoints(): void
    {
        $headers = ['Authorization' => 'Bearer '.self::API_KEY];

        $this->getJson(route('api.v1.shop.status'), $headers)
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->getJson(route('api.v1.shop.products'), $headers)->assertNotFound();
        $this->getJson(route('api.v1.shop.categories'), $headers)->assertNotFound();
        $this->getJson(route('api.v1.shop.cart.show'), $headers)->assertNotFound();
    }

    public function test_admin_can_toggle_shop_on_and_off_without_deleting_data(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create();

        $this->actingAs($admin);

        Livewire::test(ManageShopSettings::class)
            ->fillForm(['is_enabled' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(ShopSetting::current()->is_enabled);

        $headers = ['Authorization' => 'Bearer '.self::API_KEY];
        $this->getJson(route('api.v1.shop.status'), $headers)
            ->assertOk()
            ->assertJsonPath('data.enabled', true);

        $this->getJson(route('api.v1.shop.products'), $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        Livewire::test(ManageShopSettings::class)
            ->fillForm(['is_enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->getJson(route('api.v1.shop.products'), $headers)->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->getKey()]);
        $this->get('/admin/shop/products')->assertOk();
    }
}
