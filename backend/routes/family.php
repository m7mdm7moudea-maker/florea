<?php

use App\Http\Controllers\Api\FamilyController;
use Illuminate\Support\Facades\Route;

// «عائلة المتاجر»: read by the hub's server, so it has no /api prefix (the three shops share the same path)
Route::get('/family/v1/products.json', [FamilyController::class, 'feed'])->middleware('throttle:family-feed');
