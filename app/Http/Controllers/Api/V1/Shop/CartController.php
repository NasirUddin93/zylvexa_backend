<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use App\Models\CustomerToken;
use App\Models\Product;
use App\Models\User;
use App\Services\Shop\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function show(Request $request): JsonResponse
    {
        [$customer, $guestToken] = $this->resolveActors($request);
        $cart = $this->cartService->resolveCart($customer, $guestToken, false);

        return response()->json(['data' => $this->cartService->summarize($cart)]);
    }

    public function addItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        [$customer, $guestToken] = $this->resolveActors($request);
        if ($customer === null && ($guestToken === null || $guestToken === '')) {
            return response()->json(['message' => 'Missing cart token.'], 422);
        }

        $cart = $this->cartService->resolveCart($customer, $guestToken, true);
        $product = Product::query()->findOrFail($validated['product_id']);
        $updated = $this->cartService->addItem($cart, $product, (int) $validated['quantity']);

        return response()->json(['data' => $this->cartService->summarize($updated)]);
    }

    public function updateItem(Request $request, int $productId): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        [$customer, $guestToken] = $this->resolveActors($request);
        $cart = $this->cartService->resolveCart($customer, $guestToken, false);
        if ($cart === null) {
            return response()->json(['message' => 'Cart not found.'], 404);
        }

        $updated = $this->cartService->updateItemQuantity($cart, $productId, (int) $validated['quantity']);

        return response()->json(['data' => $this->cartService->summarize($updated)]);
    }

    public function removeItem(Request $request, int $productId): JsonResponse
    {
        [$customer, $guestToken] = $this->resolveActors($request);
        $cart = $this->cartService->resolveCart($customer, $guestToken, false);
        if ($cart === null) {
            return response()->json(['data' => $this->cartService->summarize(null)]);
        }

        $updated = $this->cartService->removeItem($cart, $productId);

        return response()->json(['data' => $this->cartService->summarize($updated)]);
    }

    /**
     * @return array{0: ?User, 1: ?string}
     */
    private function resolveActors(Request $request): array
    {
        $rawCustomerToken = (string) $request->header('X-Customer-Token', '');
        $token = $rawCustomerToken !== '' ? CustomerToken::findValidToken($rawCustomerToken) : null;
        $guestToken = $request->header('X-Cart-Token');

        return [$token?->user, is_string($guestToken) ? trim($guestToken) : null];
    }
}
