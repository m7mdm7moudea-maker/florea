<?php

namespace App\Support;

use GdImage;
use Throwable;

/**
 * The picture a shared link shows (WhatsApp, Facebook, X, Google): a 1200×630 JPEG made from the shop's own photos.
 * The main thing always stands whole in the middle, because WhatsApp's small preview keeps only the middle square.
 * The same file in Rafeeq and Floréa (Sumu draws its own in App\Support\ShareImage).
 */
final class ShareCard
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** Change it when the layout changes: every address changes with it. */
    public const VERSION = '2';

    private const GAP = 8;

    /**
     * Photos that fill the card: the first whole in the middle, the next two at its sides. A single photo, or a wide one,
     * runs on into its own soft colours.
     *
     * @param  list<string>  $files
     * @param  array{0: int, 1: int, 2: int}  $paper
     */
    public static function photos(array $files, array $paper, ?string $mark = null): ?string
    {
        $photos = self::open($files);
        if ($photos === []) {
            return null;
        }
        $canvas = self::canvas($paper);
        $main = $photos[0];
        $middle = (int) min(self::WIDTH, round(self::HEIGHT * imagesx($main) / imagesy($main)));
        $left = intdiv(self::WIDTH - $middle, 2);

        if (count($photos) > 2 && $middle <= self::HEIGHT) {
            $side = $left - self::GAP;
            self::cover($canvas, $photos[1], 0, $side);
            self::cover($canvas, $photos[2], self::WIDTH - $side, $side);
            self::cover($canvas, $main, $left, $middle);
        } elseif ($left > 0) {
            $fade = min(70, intdiv($middle, 6));
            self::runOn($canvas, $main, 0, $left + $fade, false);
            self::runOn($canvas, $main, self::WIDTH - $left - $fade, $left + $fade, true);
            $ground = self::canvas($paper);
            imagecopy($ground, $canvas, 0, 0, 0, 0, self::WIDTH, self::HEIGHT);
            self::cover($canvas, $main, $left, $middle);
            for ($i = 0; $i < $fade; $i++) { // the photo melts into its sides: no line where it ends
                $over = (int) round(100 * (1 - $i / $fade));
                foreach ([$left + $i, self::WIDTH - $left - 1 - $i] as $x) {
                    imagecopymerge($canvas, $ground, $x, 0, $x, 0, 1, self::HEIGHT, $over);
                }
            }
        } else {
            self::cover($canvas, $main, $left, $middle);
        }

        return self::finish($canvas, $mark, $paper);
    }

    /**
     * Book covers standing on paper, never cut: one, or three with the first in front.
     *
     * @param  list<string>  $files
     * @param  array{0: int, 1: int, 2: int}  $paper
     */
    public static function covers(array $files, array $paper, ?string $mark = null): ?string
    {
        $covers = self::open($files);
        if ($covers === []) {
            return null;
        }
        $canvas = self::canvas($paper);
        if (count($covers) > 2) {
            self::stand($canvas, $covers[1], intdiv(self::WIDTH, 2) - 340, 440);
            self::stand($canvas, $covers[2], intdiv(self::WIDTH, 2) + 340, 440);
        }
        self::stand($canvas, $covers[0], intdiv(self::WIDTH, 2), 550);

        return self::finish($canvas, $mark, $paper);
    }

    /** @return list<GdImage> */
    private static function open(array $files): array
    {
        $photos = [];
        foreach ($files as $file) {
            try {
                $photo = is_file($file) ? @imagecreatefromstring((string) file_get_contents($file)) : false;
            } catch (Throwable) {
                $photo = false;
            }
            if ($photo !== false) {
                imagepalettetotruecolor($photo);
                $photos[] = $photo;
            }
        }

        return $photos;
    }

    private static function canvas(array $paper): GdImage
    {
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        for ($y = 0; $y < self::HEIGHT; $y++) { // a little deeper towards the ground
            $t = 1 - 0.07 * $y / self::HEIGHT;
            imageline($canvas, 0, $y, self::WIDTH, $y, (int) imagecolorallocate($canvas, ...array_map(fn (int $c) => (int) ($c * $t), $paper)));
        }

        return $canvas;
    }

    /** Fills a full-height strip from the middle of a photo. */
    private static function cover(GdImage $canvas, GdImage $photo, int $x, int $width): void
    {
        [$w, $h] = [imagesx($photo), imagesy($photo)];
        $scale = max($width / $w, self::HEIGHT / $h);
        [$sw, $sh] = [(int) min($w, round($width / $scale)), (int) min($h, round(self::HEIGHT / $scale))];
        imagecopyresampled($canvas, $photo, $x, 0, intdiv($w - $sw, 2), intdiv($h - $sh, 2), $width, self::HEIGHT, $sw, $sh);
    }

    /** The strip beside a photo: the photo's own edge, mirrored and blurred until only its colours are left, and calmed by the photo's middle colour. */
    private static function runOn(GdImage $canvas, GdImage $photo, int $x, int $width, bool $right): void
    {
        [$w, $h] = [imagesx($photo), imagesy($photo)];
        $take = max(1, (int) min($w / 14, $width * $h / self::HEIGHT));
        $small = imagecreatetruecolor(4, 6);
        imagecopyresampled($small, $photo, 0, 0, $right ? $w - $take : 0, 0, 4, 6, $take, $h);
        imageflip($small, IMG_FLIP_HORIZONTAL);
        $middle = imagecreatetruecolor(4, 6);
        imagecopyresampled($middle, $photo, 0, 0, 0, 0, 1, 1, $w, $h);
        imagefill($middle, 1, 1, (int) imagecolorat($middle, 0, 0));
        // strongest at the far side, so the strip still meets the photo in the photo's own colours
        foreach ([8, 18, 30, 40] as $step => $calm) {
            $column = $right ? $step : 3 - $step;
            imagecopymerge($small, $middle, $column, 0, 1, 1, 1, 5, $calm);
            imagecopymerge($small, $middle, $column, 5, 1, 1, 1, 1, $calm);
        }
        // eased between the few colours by hand: the built-in scaling leaves bands
        $at = fn (int $i, int $j): array => [($c = (int) imagecolorat($small, $i, $j)) >> 16 & 255, $c >> 8 & 255, $c & 255];
        $soft = imagecreatetruecolor(100, 105);
        for ($i = 0; $i < 100; $i++) {
            $u = $i / 99 * 3;
            $i0 = min(2, (int) $u);
            $fu = ($u - $i0) ** 2 * (3 - 2 * ($u - $i0));
            for ($j = 0; $j < 105; $j++) {
                $v = $j / 104 * 5;
                $j0 = min(4, (int) $v);
                $fv = ($v - $j0) ** 2 * (3 - 2 * ($v - $j0));
                [$a, $b, $c, $d] = [$at($i0, $j0), $at($i0 + 1, $j0), $at($i0, $j0 + 1), $at($i0 + 1, $j0 + 1)];
                $rgb = array_map(fn (int $k) => (int) round(($a[$k] * (1 - $fu) + $b[$k] * $fu) * (1 - $fv) + ($c[$k] * (1 - $fu) + $d[$k] * $fu) * $fv), [0, 1, 2]);
                imagesetpixel($soft, $i, $j, $rgb[0] << 16 | $rgb[1] << 8 | $rgb[2]);
            }
        }
        for ($i = 0; $i < 3; $i++) {
            imagefilter($soft, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imagecopyresampled($canvas, $soft, $x, 0, 0, 0, $width, self::HEIGHT, 100, 105);
    }

    private static function stand(GdImage $canvas, GdImage $cover, int $centre, int $height): void
    {
        $width = (int) round($height * imagesx($cover) / imagesy($cover));
        if ($width > 420) { // a square cover stays inside its place
            [$width, $height] = [420, (int) round(420 * $height / $width)];
        }
        [$x, $y] = [$centre - intdiv($width, 2), intdiv(self::HEIGHT - $height, 2)];
        imagealphablending($canvas, true);
        for ($i = 14; $i > 0; $i--) {
            imagefilledrectangle($canvas, $x - $i, $y - $i + 10, $x + $width + $i, $y + $height + $i + 8, (int) imagecolorallocatealpha($canvas, 40, 30, 15, 124));
        }
        imagecopyresampled($canvas, $cover, $x, $y, 0, 0, $width, $height, imagesx($cover), imagesy($cover));
    }

    /** The shop's mark on a small disc in a lower corner, then the JPEG. */
    private static function finish(GdImage $canvas, ?string $mark, array $paper): string
    {
        if ($logo = self::open($mark === null ? [] : [$mark])[0] ?? null) {
            $size = 104;
            $big = $size * 4; // drawn large and scaled down for a smooth edge
            $disc = imagecreatetruecolor($big, $big);
            imagealphablending($disc, false);
            // an app icon brings its own ground: the disc takes its colour
            $corner = imagecolorsforindex($logo, (int) imagecolorat($logo, 2, 2));
            $ground = $corner['alpha'] < 10 ? [$corner['red'], $corner['green'], $corner['blue']] : $paper;
            imagefill($disc, 0, 0, (int) imagecolorallocatealpha($disc, ...[...$ground, 127]));
            imagefilledellipse($disc, $size * 2, $size * 2, $big - 4, $big - 4, (int) imagecolorallocatealpha($disc, ...[...$ground, 6]));
            imagealphablending($disc, true);
            $scale = $big * ($corner['alpha'] < 10 ? 0.7 : 0.78) / max(imagesx($logo), imagesy($logo));
            [$w, $h] = [(int) round(imagesx($logo) * $scale), (int) round(imagesy($logo) * $scale)];
            imagecopyresampled($disc, $logo, $size * 2 - intdiv($w, 2), $size * 2 - intdiv($h, 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
            imagecopyresampled($canvas, $disc, self::WIDTH - $size - 20, self::HEIGHT - $size - 20, 0, 0, $size, $size, $big, $big);
        }
        ob_start();
        imageinterlace($canvas, true);
        imagejpeg($canvas, null, 84); // well under the 300 KB WhatsApp accepts

        return (string) ob_get_clean();
    }
}
