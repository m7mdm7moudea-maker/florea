<?php

namespace App\Support;

use App\Models\Product;

/** Words typed in a products search box. Arabic is typed many ways: the same shape as plain() in public/admin/prices.js, so every list finds what the page shows. */
final class ProductSearch
{
    /** @return list<string> */
    public static function words(string $q): array
    {
        return preg_split('/\s+/u', self::plain($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @param list<string> $words every one of them, in either name or the code */
    public static function matches(Product $p, array $words): bool
    {
        $in = $words === [] ? '' : self::plain("{$p->name_ar} {$p->name_en} {$p->id}");

        return array_filter($words, fn ($w) => ! str_contains($in, $w)) === [];
    }

    private static function plain(string $s): string
    {
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower(trim((string) Fmt::latin($s)))) ?? '';

        return strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
    }
}
