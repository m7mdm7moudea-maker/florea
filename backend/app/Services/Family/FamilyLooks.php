<?php

namespace App\Services\Family;

/**
 * «تسوّق المشهد»: the pictures of a look are in this store's own files, family-looks/<slug>/ (look.json says where each piece is in the
 * picture). The hub only says which looks and pieces are on. A look whose files are not all here is not shown.
 */
class FamilyLooks
{
    public const DIR = 'family-looks';

    public const SIZES = [800, 1120];

    /** @return array{v: string, width: int, height: int, alt: array, layers: array<string, array{shop: string, label: array}>}|null */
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
            if (is_array($l) && preg_match('/^[a-z0-9-]{1,40}$/', (string) ($l['key'] ?? '')) === 1 && FamilyShops::known($l['shop'] ?? null)
                && self::numbers($l['box'] ?? null, 4) && self::numbers($l['spot'] ?? null, 2) && is_array($l['hit'] ?? null) && count($l['hit']) > 2) {
                $layers[$l['key']] = ['shop' => $l['shop'], 'label' => FamilyShape::text($l['label'] ?? null) ?? ['ar' => '', 'en' => '']];
            }
        }
        // part of the pictures' address, so a look drawn again is not hidden behind the visitor's own old copy
        $v = $raw;
        foreach (['base', ...array_keys($layers)] as $name) {
            foreach (self::SIZES as $size) {
                if (! is_file($f = "{$dir}/{$name}-{$size}.webp")) {
                    return null;
                }
                $v .= filesize($f).',';
            }
        }

        return ['v' => substr(md5($v), 0, 8), 'width' => $j['width'], 'height' => $j['height'], 'alt' => FamilyShape::text($j['alt'] ?? null) ?? ['ar' => '', 'en' => ''], 'layers' => $layers];
    }

    /** The look for a product's page: one it is in, or else one with a piece of its category from this store. */
    public static function forProduct(array $looks, string $id, string $cat): ?array
    {
        $has = fn (string $key, string $value) => collect($looks)->first(fn ($l) => collect($l['layers'])->contains(fn ($x) => $x['shop'] === FamilyShops::me() && $x[$key] === $value));

        return $has('id', $id) ?? $has('cat', $cat);
    }

    private static function numbers(mixed $v, int $count): bool
    {
        return is_array($v) && count($v) === $count && array_filter($v, fn ($n) => ! (is_int($n) || is_float($n)) || $n < 0 || $n > 1) === [];
    }
}
