<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\UploadPruner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $file = $request->file('photo');
        $ext = match ($file->guessExtension()) {
            'png' => 'png',
            'webp' => 'webp',
            default => 'jpg',
        };
        $name = Str::random(40).'.'.$ext;
        $file->storeAs('order-photos/pending', $name, 'local');

        // Lottery cleanup, so no cron is needed.
        if (random_int(1, 100) <= (int) config('florea.uploads.prune_lottery_percent')) {
            try {
                app(UploadPruner::class)->prune();
            } catch (\Throwable $e) {
                report($e); // cleanup must never turn a stored upload into an error
            }
        }

        return response()->json(['photo' => 'pending/'.$name], 201);
    }
}
