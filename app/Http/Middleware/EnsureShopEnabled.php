<?php

namespace App\Http\Middleware;

use App\Models\ShopSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureShopEnabled
{
    /**
     * Block public shop API endpoints whenever the Shop module is disabled.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ShopSetting::current()->is_enabled) {
            return response()->json([
                'message' => 'The shop module is currently unavailable.',
                'shop_enabled' => false,
            ], Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
