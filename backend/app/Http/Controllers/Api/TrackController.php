<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackController extends Controller
{
    public function show(Request $request, OrderTracker $tracker): JsonResponse
    {
        $code = $request->input('code');
        $phone = $request->input('phone');
        $found = is_string($code) && is_string($phone) ? $tracker->find($code, $phone) : null;

        // Same body for "no such code" and "wrong phone" so codes can't be probed.
        return $found === null
            ? response()->json(['error' => 'not_found'], 404)
            : response()->json($found, 200, [], JSON_UNESCAPED_UNICODE);
    }
}
