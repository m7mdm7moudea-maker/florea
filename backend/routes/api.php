<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\TrackController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/catalog', [CatalogController::class, 'show']);
});

Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:orders');
Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:uploads');
Route::post('/track', [TrackController::class, 'show'])->middleware('throttle:track');
