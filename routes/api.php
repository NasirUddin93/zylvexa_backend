<?php

use App\Http\Controllers\Api\V1\InquiryController;
use App\Http\Middleware\EnsureFrontendApiKey;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware([EnsureFrontendApiKey::class, 'throttle:frontend-api'])
    ->group(function (): void {
        Route::post('inquiries', [InquiryController::class, 'store'])->name('api.v1.inquiries.store');
    });
