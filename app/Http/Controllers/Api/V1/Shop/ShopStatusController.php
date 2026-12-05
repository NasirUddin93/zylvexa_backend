<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use App\Models\ShopSetting;
use Illuminate\Http\JsonResponse;

class ShopStatusController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = ShopSetting::current();

        return response()->json([
            'data' => [
                'enabled' => (bool) $settings->is_enabled,
                'store_name' => $settings->store_name,
                'currency_code' => $settings->currency_code,
                'currency_symbol' => $settings->currency_symbol,
                'free_shipping_threshold' => $settings->free_shipping_threshold !== null
                    ? (string) $settings->free_shipping_threshold
                    : null,
            ],
        ]);
    }
}
