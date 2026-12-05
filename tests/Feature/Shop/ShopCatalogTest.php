<?php

namespace Tests\Feature\Shop;

use App\Enums\ProductStatus;
use App\Filament\Resources\Shop\Products\Pages\CreateProduct;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Models\SpecificationDefinition;
use App\Models\SpecificationGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShopCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'test-frontend-key';

    protected function setUp(): void
    {
        parent::setUp();

        config(['inquiries.api_key' => self::API_KEY]);
        ShopSetting::current()->update(['is_enabled' => true]);
    }

    public function test_admin_can_create_product_and_discount_cannot_exceed_regular_price(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $category = Category::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($admin);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Zebra ZD220 Barcode Printer',
                'slug' => 'zebra-zd220',
                'sku' => 'ZBR-ZD220',
                'category_id' => $category->getKey(),
                'brand_id' => $brand->getKey(),
                'description' => '<p>Reliable thermal printer.</p>',
                'regular_price' => 18000,
                'discount_price' => 19000,
                'stock_quantity' => 5,
                'status' => ProductStatus::Active->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['discount_price']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Zebra ZD220 Barcode Printer',
                'slug' => 'zebra-zd220',
                'sku' => 'ZBR-ZD220',
                'category_id' => $category->getKey(),
                'brand_id' => $brand->getKey(),
                'description' => '<p>Reliable thermal printer.</p>',
                'regular_price' => 18000,
                'discount_price' => 16500,
                'stock_quantity' => 5,
                'status' => ProductStatus::Active->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('products', [
            'sku' => 'ZBR-ZD220',
            'discount_price' => '16500.00',
        ]);
    }

    public function test_catalog_filters_search_sorting_and_product_details_work(): void
    {
        $headers = ['Authorization' => 'Bearer '.self::API_KEY];
        $printers = Category::factory()->create(['name' => 'Barcode Printers', 'slug' => 'barcode-printers']);
        $scanners = Category::factory()->create(['name' => 'Barcode Scanners', 'slug' => 'barcode-scanners']);
        $zebra = Brand::factory()->create(['name' => 'Zebra', 'slug' => 'zebra']);

        $group = SpecificationGroup::query()->create(['name' => 'Technical Specifications', 'sort_order' => 1]);
        $dpi = SpecificationDefinition::query()->create([
            'category_id' => $printers->getKey(),
            'specification_group_id' => $group->getKey(),
            'name' => 'Resolution',
            'code' => 'resolution',
            'unit' => 'DPI',
            'sort_order' => 1,
        ]);

        $cheap = Product::factory()->create([
            'category_id' => $printers->getKey(),
            'brand_id' => $zebra->getKey(),
            'name' => 'Thermal Printer Lite',
            'slug' => 'thermal-printer-lite',
            'regular_price' => 8500,
            'stock_quantity' => 10,
        ]);
        $cheap->specificationValues()->create([
            'specification_definition_id' => $dpi->getKey(),
            'value' => '203',
        ]);

        Product::factory()->featured()->create([
            'category_id' => $printers->getKey(),
            'brand_id' => $zebra->getKey(),
            'name' => 'Industrial Printer Pro',
            'slug' => 'industrial-printer-pro',
            'regular_price' => 25000,
            'discount_price' => 22000,
        ]);

        Product::factory()->draft()->create([
            'category_id' => $printers->getKey(),
            'name' => 'Draft Hidden Printer',
        ]);

        Product::factory()->create([
            'category_id' => $scanners->getKey(),
            'name' => '2D USB Scanner',
            'regular_price' => 4500,
        ]);

        $this->getJson(route('api.v1.shop.products', ['category' => 'barcode-printers', 'sort' => 'price_asc']), $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'thermal-printer-lite');

        $this->getJson(route('api.v1.shop.products', ['q' => 'Industrial']), $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.discount_percentage', 12);

        $this->getJson(route('api.v1.shop.products.show', 'thermal-printer-lite'), $headers)
            ->assertOk()
            ->assertJsonPath('data.specifications.0.name', 'Resolution')
            ->assertJsonPath('data.specifications.0.value', '203')
            ->assertJsonPath('data.specifications.0.unit', 'DPI')
            ->assertJsonCount(1, 'data.related_products');
    }
}
