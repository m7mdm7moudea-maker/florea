<?php

namespace App\Services\Family;

/**
 * «تسوّق المشهد»: the pictures of a look are in this store's own files, family-looks/<slug>/ (look.json says where each piece is in the
 * picture). The hub only says which looks and pieces are on. A look whose files are not all here is not shown.
 *
 * A look may have more moments after its first one (look.json "frames": the same place, and the woman sits or reads), each with its own
 * pictures in family-looks/<slug>/<frame>/. A moment that is not right or not complete is left out alone, and the look goes on without it.
 */
class FamilyLooks
{
    public const DIR = 'family-looks';

    public const SIZES = [800, 1120];

    /** @return array{v: string, width: int, height: int, alt: array, layers: array<string, array{shop: string, label: array}>, label: array, frames: list<array{key: string, label: array, alt: array}>}|null */
    public static function files(string $slug): ?array
    {
        $dir = config('florea.store_dir').'/'.self::DIR.'/'.$slug;
        if (preg_match('/^[a-z0-9-]{1,80}$/', $slug) !== 1 || ! is_file($dir.'/look.json')) {
            return null;
        }
        $raw = (string) file_get_contents($dir.'/look.json');
        $j = json_decode($raw, true);
        if (! is_array($j) || ($j['slug'] ?? null) !== $slug || ! is_int($j['width'] ?? null) || ! is_int($j['height'] ?? null) || $j['width'] < 1 || $j['height'] < 1 || ! is_array($j['layers'] ?? null)) {
            return null;
        }
        $layers = [];
        foreach ($j['layers'] as $l) {
            if (is_array($l) && self::key($l['key'] ?? null) && FamilyShops::known($l['shop'] ?? null) && self::placed($l)) {
                $layers[$l['key']] = ['shop' => $l['shop'], 'label' => FamilyShape::text($l['label'] ?? null) ?? ['ar' => '', 'en' => '']];
            }
        }
        // part of the pictures' address, so a look drawn again is not hidden behind the visitor's own old copy
        $sizes = self::pictures($dir, array_keys($layers));
        if ($sizes === null) {
            return null;
        }
        $v = $raw.$sizes;
        $title = FamilyShape::text($j['title'] ?? null) ?? ['ar' => '', 'en' => ''];
        $alt = FamilyShape::text($j['alt'] ?? null) ?? ['ar' => '', 'en' => ''];
        $frames = [];
        foreach (is_array($j['frames'] ?? null) ? $j['frames'] : [] as $f) {
            $label = is_array($f) ? FamilyShape::text($f['label'] ?? null) : null;
            if ($label === null || ! self::key($f['key'] ?? null) || isset($frames[$f['key']]) || ! is_array($f['layers'] ?? null) || $f['layers'] === []) {
                continue;
            }
            $keys = array_map(fn ($l) => is_array($l) && self::placed($l) && is_string($l['key'] ?? null) && isset($layers[$l['key']]) ? $l['key'] : null, $f['layers']);
            if (in_array(null, $keys, true) || count(array_unique($keys)) !== count($keys) || ($sizes = self::pictures($dir.'/'.$f['key'], $keys)) === null) {
                continue;
            }
            $v .= $sizes;
            $frames[$f['key']] = ['key' => $f['key'], 'label' => $label, 'alt' => FamilyShape::text($f['alt'] ?? null) ?? $alt];
        }

        return ['v' => substr(md5($v), 0, 8), 'width' => $j['width'], 'height' => $j['height'], 'alt' => $alt, 'layers' => $layers,
            'label' => FamilyShape::text($j['label'] ?? null) ?? $title, 'frames' => array_values($frames)];
    }

    /** The look for a product's page: one it is in, or else one with a piece of its category from this store. */
    public static function forProduct(array $looks, string $id, string $cat): ?array
    {
        $has = fn (string $key, string $value) => collect($looks)->first(fn ($l) => collect($l['layers'])->contains(fn ($x) => $x['shop'] === FamilyShops::me() && $x[$key] === $value));

        return $has('id', $id) ?? $has('cat', $cat);
    }

    private static function key(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-z0-9-]{1,40}$/', $v) === 1;
    }

    /** Where a piece is in a picture: its box, its dot and the area that answers. */
    private static function placed(array $l): bool
    {
        return self::numbers($l['box'] ?? null, 4) && self::numbers($l['spot'] ?? null, 2) && is_array($l['hit'] ?? null) && count($l['hit']) > 2
            && array_filter($l['hit'], fn ($q) => ! self::numbers($q, 2)) === [];
    }

    /** The sizes of a picture's files and its pieces' files, or null when one is missing. */
    private static function pictures(string $dir, array $keys): ?string
    {
        $out = '';
        foreach (['base', ...$keys] as $name) {
            foreach (self::SIZES as $size) {
                if (! is_file($f = "{$dir}/{$name}-{$size}.webp")) {
                    return null;
                }
                $out .= filesize($f).',';
            }
        }

        return $out;
    }

    private static function numbers(mixed $v, int $count): bool
    {
        return is_array($v) && count($v) === $count && array_filter($v, fn ($n) => ! (is_int($n) || is_float($n)) || $n < 0 || $n > 1) === [];
    }
}
