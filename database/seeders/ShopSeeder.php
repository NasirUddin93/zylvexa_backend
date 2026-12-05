<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\ShippingZone;
use App\Models\ShopSetting;
use App\Models\SpecificationDefinition;
use App\Models\SpecificationGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ShopSeeder extends Seeder
{
    public function run(): void
    {
        if (ShopSetting::query()->doesntExist()) {
            ShopSetting::query()->create([
                'is_enabled' => false,
                'store_name' => 'Zylvexa Shop',
                'currency_code' => 'BDT',
                'currency_symbol' => '৳',
                'order_number_prefix' => 'ZXO',
            ]);
        }

        $categories = [
            'Barcode Printers',
            'POS Printers',
            'Barcode Scanners',
            'RFID Readers',
            'POS Hardware',
            'Thermal Printers',
            'Accessories',
            'Other IT Equipment',
        ];

        $categoryModels = [];
        foreach ($categories as $index => $name) {
            $categoryModels[$name] = Category::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ],
            );
        }

        $generalGroup = SpecificationGroup::query()->firstOrCreate(
            ['name' => 'Technical Specifications'],
            ['sort_order' => 1],
        );
        $connectivityGroup = SpecificationGroup::query()->firstOrCreate(
            ['name' => 'Connectivity & Compatibility'],
            ['sort_order' => 2],
        );

        $defaultSpecs = [
            'Barcode Printers' => [
                ['name' => 'Resolution', 'code' => 'resolution', 'unit' => 'DPI', 'group' => $generalGroup],
                ['name' => 'Printing Speed', 'code' => 'printing_speed', 'unit' => 'mm/s', 'group' => $generalGroup],
                ['name' => 'Printing Width', 'code' => 'printing_width', 'unit' => 'mm', 'group' => $generalGroup],
                ['name' => 'Printing Method', 'code' => 'printing_method', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Connectivity', 'code' => 'connectivity', 'unit' => null, 'group' => $connectivityGroup],
            ],
            'Barcode Scanners' => [
                ['name' => 'Scan Type', 'code' => 'scan_type', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Scan Technology', 'code' => 'scan_technology', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Reading Distance', 'code' => 'reading_distance', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Interface', 'code' => 'interface', 'unit' => null, 'group' => $connectivityGroup],
                ['name' => 'Compatibility', 'code' => 'compatibility', 'unit' => null, 'group' => $connectivityGroup],
            ],
            'RFID Readers' => [
                ['name' => 'Frequency', 'code' => 'frequency', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Protocol', 'code' => 'protocol', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Reading Range', 'code' => 'reading_range', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Supported Tags', 'code' => 'supported_tags', 'unit' => null, 'group' => $generalGroup],
                ['name' => 'Interface', 'code' => 'interface', 'unit' => null, 'group' => $connectivityGroup],
            ],
        ];

        foreach ($defaultSpecs as $categoryName => $specs) {
            $category = $categoryModels[$categoryName] ?? null;
            if (! $category) {
                continue;
            }
            foreach ($specs as $i => $spec) {
                SpecificationDefinition::query()->firstOrCreate(
                    ['category_id' => $category->getKey(), 'code' => $spec['code']],
                    [
                        'specification_group_id' => $spec['group']->getKey(),
                        'name' => $spec['name'],
                        'unit' => $spec['unit'],
                        'sort_order' => $i + 1,
                    ],
                );
            }
        }

        $paymentMethods = [
            [
                'code' => 'cod',
                'name' => 'Cash on Delivery',
                'description' => 'Pay in cash when your hardware is delivered.',
                'instructions' => 'Please keep the exact payable amount ready at delivery.',
                'is_active' => true,
                'requires_verification' => false,
                'sort_order' => 1,
            ],
            [
                'code' => 'bank_transfer',
                'name' => 'Bank Transfer',
                'description' => 'Direct bank deposit or EFT / BEFTN / NPSB transfer.',
                'instructions' => 'Include your Order Number as the transfer reference. Our team verifies payment before dispatch.',
                'is_active' => true,
                'requires_verification' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'bkash',
                'name' => 'bKash',
                'description' => 'Mobile Financial Service payment via bKash.',
                'instructions' => 'Send payment and enter your bKash Transaction ID.',
                'is_active' => false,
                'requires_verification' => true,
                'sort_order' => 3,
            ],
            [
                'code' => 'nagad',
                'name' => 'Nagad',
                'description' => 'Mobile Financial Service payment via Nagad.',
                'instructions' => 'Send payment and enter your Nagad Transaction ID.',
                'is_active' => false,
                'requires_verification' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($paymentMethods as $method) {
            PaymentMethod::query()->firstOrCreate(['code' => $method['code']], $method);
        }

        $zones = [
            [
                'code' => 'inside_dhaka',
                'name' => 'Inside Dhaka',
                'charge' => 80,
                'free_above_amount' => null,
                'estimated_days' => '1-2 business days',
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'outside_dhaka',
                'name' => 'Outside Dhaka',
                'charge' => 150,
                'free_above_amount' => null,
                'estimated_days' => '2-4 business days',
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'special_delivery',
                'name' => 'Express / Same-Day Courier',
                'charge' => 250,
                'free_above_amount' => null,
                'estimated_days' => 'Same day (Dhaka Metro)',
                'is_active' => false,
                'sort_order' => 3,
            ],
        ];

        foreach ($zones as $zone) {
            ShippingZone::query()->firstOrCreate(['code' => $zone['code']], $zone);
        }
    }
}
