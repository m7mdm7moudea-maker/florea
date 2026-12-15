<?php

namespace App\Support\Merchant;

use Throwable;

/**
 * The product file's pictures as JPEG: Meta's catalogue asks for JPEG or PNG and the shops keep their photos as WebP.
 * The copy is made the first time its address is asked for and kept; the shop's own pages are not touched.
 * The same file in the three shops (Floréa makes the copies while it writes its pages).
 */
final class FeedPhoto
{
    /** The photo's address in the feed: a WebP of this site as /feeds/photos/<its path>.jpg, anything else as it is. */
    public static function url(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        if (! str_ends_with($path, '.webp') || ($host !== null && $host !== parse_url(url('/'), PHP_URL_HOST))) {
            return $url;
        }

        return url('/feeds/photos'.$path.'.jpg');
    }

    /** The kept JPEG of a public WebP («media/a.webp»), or null when there is no such photo. */
    public static function file(string $path): ?string
    {
        $roots = str_starts_with($path, 'storage/') ? [storage_path('app/public'), substr($path, 8)] : [public_path(), $path];
        $root = realpath($roots[0]);
        $photo = realpath($roots[0].'/'.$roots[1]);
        if ($root === false || $photo === false || ! str_ends_with($photo, '.webp') || ! str_starts_with($photo, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }
        $jpeg = storage_path('app/private/feed-photos/'.sha1($path.'|'.filemtime($photo)).'.jpg');

        return is_file($jpeg) || self::convert($photo, $jpeg) ? $jpeg : null;
    }

    public static function convert(string $photo, string $jpeg): bool
    {
        try {
            $from = imagecreatefromwebp($photo);
            if ($from === false) {
                return false;
            }
            // JPEG has no transparency: what was clear becomes white
            $to = imagecreatetruecolor(imagesx($from), imagesy($from));
            imagefill($to, 0, 0, (int) imagecolorallocate($to, 255, 255, 255));
            imagecopy($to, $from, 0, 0, 0, 0, imagesx($from), imagesy($from));
            if (! is_dir(dirname($jpeg))) {
                @mkdir(dirname($jpeg), 0755, true);
            }
            // written beside it first, so nobody is ever given half a picture
            $part = $jpeg.'.'.bin2hex(random_bytes(4));

            return imagejpeg($to, $part, 88) && rename($part, $jpeg);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
