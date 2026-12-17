<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StorePages;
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
            $rules['w'.$size] = ['required', 'file', 'mimetypes:image/webp,image/jpeg', 'max:3072', 'dimensions:max_width=1300,max_height=4000'];
        }
        $request->validate($rules, [
            'required' => 'لازم ترفع الصورة بالمقاسات التلاتة.',
            'mimetypes' => 'الصورة لازم تكون WebP أو JPG.',
            'dimensions' => 'الصورة مقاسها كبير. صغّرها الأول.',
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
            $path = 'products/'.$product->id.'/'.basename($stem).'-'.$size.'.webp';
            $file = $request->file('w'.$size);
            $bytes = $this->asWebp($file->getRealPath(), (string) $file->getMimeType());
            if ($bytes === null) {
                $disk->delete(array_map(fn ($z) => 'products/'.$product->id.'/'.basename($stem).'-'.$z.'.webp', self::SIZES));

                return response()->json(['message' => 'ماقدرناش نجهّز الصورة.', 'errors' => ['w800' => ['ماقدرناش نجهّز الصورة. جرّب صورة تانية.']]], 422);
            }
            $disk->put($path, $bytes);
        }

        $images[] = rtrim((string) config('app.url'), '/').'/storage/'.$stem.'-800.webp';
        $product->update(['images' => $images]);

        return response()->json(['images' => $product->imageUrls()]);
    }

    /** The picture a shared link of the product shows, for the dashboard: the same drawing as on its page. */
    public function share(Product $product, StorePages $pages)
    {
        $jpeg = $pages->productCard((string) config('florea.store_dir'), array_values($product->images ?? []));
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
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

    /** WebP bytes as-is, or a JPEG converted with GD; null when GD cannot do it. */
    private function asWebp(string $path, string $mime): ?string
    {
        if ($mime === 'image/webp') {
            return (string) file_get_contents($path);
        }
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromjpeg')) {
            return null;
        }
        $img = @imagecreatefromjpeg($path);
        if ($img === false) {
            return null;
        }
        ob_start();
        $ok = imagewebp($img, null, 85);
        $out = (string) ob_get_clean();
        imagedestroy($img);

        return $ok && $out !== '' ? $out : null;
    }
}
