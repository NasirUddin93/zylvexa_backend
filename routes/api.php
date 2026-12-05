<?php

use App\Http\Controllers\Api\V1\InquiryController;
use App\Http\Controllers\Api\V1\Shop\AccountController;
use App\Http\Controllers\Api\V1\Shop\CartController;
use App\Http\Controllers\Api\V1\Shop\CatalogController;
use App\Http\Controllers\Api\V1\Shop\CheckoutController;
use App\Http\Controllers\Api\V1\Shop\CustomerAuthController;
use App\Http\Controllers\Api\V1\Shop\MediaController;
use App\Http\Controllers\Api\V1\Shop\ShopStatusController;
use App\Http\Middleware\AuthenticateCustomer;
use App\Http\Middleware\EnsureFrontendApiKey;
use App\Http\Middleware\EnsureShopEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware([EnsureFrontendApiKey::class])
    ->group(function (): void {
        Route::post('inquiries', [InquiryController::class, 'store'])
            ->middleware('throttle:frontend-api')
            ->name('api.v1.inquiries.store');

        Route::prefix('shop')
            ->middleware('throttle:shop-api')
            ->group(function (): void {
                Route::get('status', [ShopStatusController::class, 'show'])->name('api.v1.shop.status');

                Route::middleware([EnsureShopEnabled::class])->group(function (): void {
                    Route::get('categories', [CatalogController::class, 'categories'])->name('api.v1.shop.categories');
                    Route::get('brands', [CatalogController::class, 'brands'])->name('api.v1.shop.brands');
                    Route::get('products', [CatalogController::class, 'products'])->name('api.v1.shop.products');
                    Route::get('products/{slug}', [CatalogController::class, 'show'])->name('api.v1.shop.products.show');
                    Route::get('media/{path}', [MediaController::class, 'show'])->where('path', '.*')->name('api.v1.shop.media');

                    Route::get('cart', [CartController::class, 'show'])->name('api.v1.shop.cart.show');
                    Route::post('cart/items', [CartController::class, 'addItem'])->name('api.v1.shop.cart.items.add');
                    Route::patch('cart/items/{productId}', [CartController::class, 'updateItem'])->name('api.v1.shop.cart.items.update');
                    Route::delete('cart/items/{productId}', [CartController::class, 'removeItem'])->name('api.v1.shop.cart.items.remove');

                    Route::post('auth/register', [CustomerAuthController::class, 'register'])->name('api.v1.shop.auth.register');
                    Route::post('auth/login', [CustomerAuthController::class, 'login'])->name('api.v1.shop.auth.login');
                    Route::post('auth/forgot-password', [CustomerAuthController::class, 'forgotPassword'])->name('api.v1.shop.auth.forgot');
                    Route::post('auth/reset-password', [CustomerAuthController::class, 'resetPassword'])->name('api.v1.shop.auth.reset');

                    Route::middleware([AuthenticateCustomer::class])->group(function (): void {
                        Route::post('auth/logout', [CustomerAuthController::class, 'logout'])->name('api.v1.shop.auth.logout');
                        Route::get('auth/me', [CustomerAuthController::class, 'me'])->name('api.v1.shop.auth.me');

                        Route::get('checkout/options', [CheckoutController::class, 'options'])->name('api.v1.shop.checkout.options');
                        Route::post('checkout/preview', [CheckoutController::class, 'preview'])->name('api.v1.shop.checkout.preview');
                        Route::post('checkout/orders', [CheckoutController::class, 'placeOrder'])->name('api.v1.shop.checkout.orders');

                        Route::get('account/orders', [AccountController::class, 'orders'])->name('api.v1.shop.account.orders');
                        Route::get('account/orders/{orderNumber}', [AccountController::class, 'orderDetail'])->name('api.v1.shop.account.orders.show');
                        Route::post('account/orders/{orderNumber}/cancel', [AccountController::class, 'cancelOrder'])->name('api.v1.shop.account.orders.cancel');
                        Route::patch('account/profile', [AccountController::class, 'updateProfile'])->name('api.v1.shop.account.profile');

                        Route::get('account/addresses', [AccountController::class, 'addresses'])->name('api.v1.shop.account.addresses');
                        Route::post('account/addresses', [AccountController::class, 'storeAddress'])->name('api.v1.shop.account.addresses.store');
                        Route::patch('account/addresses/{addressId}', [AccountController::class, 'updateAddress'])->name('api.v1.shop.account.addresses.update');
                        Route::delete('account/addresses/{addressId}', [AccountController::class, 'deleteAddress'])->name('api.v1.shop.account.addresses.delete');
                    });
                });
            });
    });
