<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Family\FamilyFeed;
use App\Services\Family\FamilyView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FamilyController extends Controller
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** GET /api/family: what the static store shows of its sister shops, already filtered. */
    public function show(FamilyView $view): JsonResponse
    {
        return response()->json($view->forStore(), 200, [], self::JSON)->header('Cache-Control', 'public, max-age=60');
    }

    /** GET /family/v1/products.json: this store's products for its sister shops. Public: only what the store already shows. */
    public function feed(Request $request, FamilyFeed $feed): JsonResponse
    {
        $q = $request->query('q');
        $ids = $request->query('ids');

        return response()->json($feed->toArray(
            is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            is_string($ids) && trim($ids) !== '' ? array_slice(array_filter(array_map('trim', explode(',', $ids))), 0, 50) : null,
            (int) (is_numeric($request->query('limit')) ? $request->query('limit') : 50),
        ), 200, [], self::JSON)->header('Cache-Control', 'public, max-age=300');
    }
}
