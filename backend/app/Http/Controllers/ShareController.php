<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\StorePages;
use Illuminate\Contracts\View\View;

class ShareController extends Controller
{
    /** Share page with OG meta for WhatsApp/Facebook previews; humans are redirected to the store page. */
    public function show(string $id): View
    {
        $product = Product::query()
            ->where('visible', true)
            ->whereHas('category', fn ($q) => $q->where('visible', true))
            ->findOrFail($id);

        $store = rtrim((string) config('florea.store_url'), '/');
        $hasJpeg = is_file(base_path('../assets/img/og/'.$product->id.'.jpg'));
        $image = $hasJpeg
            ? $store.'/assets/img/og/'.rawurlencode($product->id).'.jpg'
            : ($product->imageUrls()[0] ?? null);

        return view('share.product', [
            'product' => $product,
            'brand' => config('florea.brand_ar'),
            'target' => app(StorePages::class)->url($product->id),
            'page' => url('/p/'.rawurlencode($product->id)),
            'image' => $image,
            'hasJpeg' => $hasJpeg,
        ]);
    }
}
