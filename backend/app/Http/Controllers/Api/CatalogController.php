<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CatalogExporter;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function show(CatalogExporter $exporter): JsonResponse
    {
        return response()->json($exporter->toArray(), 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=60');
    }
}
