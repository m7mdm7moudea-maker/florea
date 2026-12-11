<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\MoreController;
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
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    // Stubs: Task 6 (dashboard) and Task 14 (badge) replace these.
    Route::get('/', fn () => response('<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>لوحة فلوريا</title><p>أهلًا بيك في لوحة فلوريا</p>'))->name('home');
    Route::get('badge', fn () => response()->json(['new_orders' => 0]))->name('badge');
});
