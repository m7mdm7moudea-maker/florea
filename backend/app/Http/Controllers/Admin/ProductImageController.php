<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductImageController extends Controller
{
    private const MAX_IMAGES = 10;
    private const SIZES = [1200, 800, 400];

    public function store(Request $request, Product $product)
    {
        $rules = [];
        foreach (self::SIZES as $size) {
            $rules['w'.$size] = ['required', 'file', 'mimetypes:image/webp', 'max:3072'];
        }
        $request->validate($rules, [
            'required' => 'لازم ترفع الصورة بالمقاسات التلاتة.',
            'mimetypes' => 'الصورة لازم تكون WebP.',
            'max' => 'الصورة أكبر من 3 ميجا.',
            'uploaded' => 'الصورة ماترفعتش. جرّب تاني.',
        ]);

        $images = array_values($product->images ?? []);
        if (count($images) >= self::MAX_IMAGES) {
            return response()->json(['message' => 'وصلت لأقصى عدد صور (10).', 'errors' => ['w800' => ['وصلت لأقصى عدد صور (10).']]], 422);
        }

        $stem = 'products/'.$product->id.'/'.Str::random(20);
        $disk = Storage::disk('public');
        foreach (self::SIZES as $size) {
            $disk->putFileAs('products/'.$product->id, $request->file('w'.$size), basename($stem).'-'.$size.'.webp');
        }

        $images[] = rtrim((string) config('app.url'), '/').'/storage/'.$stem.'-800.webp';
        $product->update(['images' => $images]);

        return response()->json(['images' => $product->imageUrls()]);
    }

    public function reorder(Request $request, Product $product)
    {
        $images = array_values($product->images ?? []);
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']]);
        $order = array_map('intval', $data['order']);
        $sorted = $order;
        sort($sorted);
        if ($sorted !== range(0, count($images) - 1)) {
            return response()->json(['message' => 'الترتيب مش مظبوط.', 'errors' => ['order' => ['الترتيب مش مظبوط.']]], 422);
        }

        $product->update(['images' => array_map(fn ($i) => $images[$i], $order)]);

        return response()->json(['images' => $product->imageUrls()]);
    }

    public function destroy(Product $product, int $index)
    {
        $images = array_values($product->images ?? []);
        abort_unless(isset($images[$index]), 404);

        $stem = $this->uploadedStem($product, $images[$index]);
        if ($stem !== null) {
            Storage::disk('public')->delete([$stem.'-1200.webp', $stem.'-800.webp', $stem.'-400.webp']);
        }
        array_splice($images, $index, 1);
        $product->update(['images' => $images]);

        return response()->json(['images' => $product->imageUrls()]);
    }

    /** Disk path (without the size suffix) when the URL is one of our own uploads for this product; null for seed or foreign paths. */
    private function uploadedStem(Product $product, string $url): ?string
    {
        $prefix = rtrim((string) config('app.url'), '/').'/storage/';
        if (! str_starts_with($url, $prefix)) {
            return null;
        }
        $rel = substr($url, strlen($prefix));
        if (! preg_match('#^products/'.preg_quote($product->id, '#').'/[A-Za-z0-9]{20}-800\.webp$#', $rel)) {
            return null;
        }

        return substr($rel, 0, -strlen('-800.webp'));
    }
}
