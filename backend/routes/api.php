<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountOrderController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\TrackController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Middleware\AuthenticateCustomer;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/catalog', [CatalogController::class, 'show']);
});

Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:orders');
Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:uploads');
Route::post('/track', [TrackController::class, 'show'])->middleware('throttle:track');

// store accounts (bearer token, see App\Services\CustomerTokens)
Route::prefix('account')->group(function () {
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:account-register');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:account-login');

    Route::middleware(['throttle:account', AuthenticateCustomer::class])->group(function () {
        Route::get('/me', [AccountController::class, 'me']);
        Route::post('/logout', [AccountController::class, 'logout']);
        Route::put('/favourites', [AccountController::class, 'favourites']);
        Route::put('/bag', [AccountController::class, 'bag']);
        Route::post('/password', [AccountController::class, 'password'])->middleware('throttle:account-login');
        Route::get('/orders', [AccountOrderController::class, 'index']);
        Route::post('/orders/claim', [AccountOrderController::class, 'claim'])->middleware('throttle:account-claim');
    });
});
