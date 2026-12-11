<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\Storage;

class OrderPhotoController extends Controller
{
    /** Private frame photos live on the local (non-public) disk and are only streamed to a logged-in admin. */
    public function show(Order $order, OrderItem $item)
    {
        abort_unless($item->order_id === $order->id && $item->photo_path !== null, 404);
        $path = 'order-photos/'.$item->photo_path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
