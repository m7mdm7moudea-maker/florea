<?php

use App\Http\Controllers\ShareController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::get('/p/{id}', [ShareController::class, 'show'])->where('id', '[a-z0-9-]+');
Route::get('/sitemap.xml', [SitemapController::class, 'show']);
