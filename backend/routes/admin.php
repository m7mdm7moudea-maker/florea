<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\MoreController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

// Loaded under prefix "admin" and name "admin." (bootstrap/app.php).
Route::middleware(NoIndex::class)->group(function () {
    Route::middleware('throttle:20,1')->group(function () {
        Route::get('setup', [SetupController::class, 'show'])->name('setup');
        Route::post('setup', [SetupController::class, 'store'])->name('setup.store');
    });
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.store');
});

Route::middleware(['auth', NoIndex::class])->group(function () {
    Route::get('more', MoreController::class)->name('more');

    Route::resource('products', ProductController::class)->except(['show']);
    Route::post('products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
    Route::post('products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
    Route::put('products/{product}/images', [ProductImageController::class, 'reorder'])->name('products.images.reorder');
    Route::delete('products/{product}/images/{index}', [ProductImageController::class, 'destroy'])->whereNumber('index')->name('products.images.destroy');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    // Stubs: Task 6 (dashboard) and Task 14 (badge) replace these.
    Route::get('/', fn () => response('<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>لوحة فلوريا</title><p>أهلًا بيك في لوحة فلوريا</p>'))->name('home');
    Route::get('badge', fn () => response()->json(['new_orders' => 0]))->name('badge');
});
