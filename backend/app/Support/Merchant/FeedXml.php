<?php

namespace App\Support\Merchant;

/**
 * A product file for Google Merchant Center, which Meta's catalogue reads too (RSS 2.0 with Google's `g:` fields).
 * The same file in the three shops: what goes in it is each shop's own (MerchantFeed).
 */
final class FeedXml
{
    public const TITLE = 150;

    public const DESCRIPTION = 5000;

    /** Google reads at most ten more pictures. */
    public const MORE_IMAGES = 10;

    /**
     * @param  iterable<array<string, string|int|list<string>|null>>  $items  field without its `g:` => value; a list repeats
     *                                                                        the field, null or '' leaves it out
     */
    public static function render(string $title, string $link, string $description, iterable $items): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">'."\n<channel>\n"
            .'<title>'.self::e($title).'</title><link>'.self::e($link).'</link><description>'.self::e($description)."</description>\n";
        foreach ($items as $item) {
            $xml .= '<item>';
            foreach ($item as $field => $value) {
                foreach ((array) $value as $one) {
                    if ((string) $one !== '') {
                        $xml .= "<g:{$field}>".self::e((string) $one)."</g:{$field}>";
                    }
                }
            }
            $xml .= "</item>\n";
        }

        return $xml."</channel>\n</rss>\n";
    }

    /**
     * The two prices as Google names them: `price` is the full one, `sale_price` what is paid when that is less.
     *
     * @return array{price: string, sale_price: ?string}
     */
    public static function prices(int $now, ?int $was): array
    {
        $sale = $was !== null && $was > $now;

        return ['price' => ($sale ? $was : $now).' EGP', 'sale_price' => $sale ? $now.' EGP' : null];
    }

    /** Plain text on one line per paragraph, no tags, cut at a word. */
    public static function text(?string $text, int $max): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('~<(?:br|/p|/li|/h\d)[^>]*>~i', "\n", (string) $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace(['/[^\S\n]+/u', '/\s*\n\s*/u'], [' ', "\n"], $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);

        return rtrim((string) (preg_replace('/\s+\S*$/u', '', $cut) ?: $cut)).'…';
    }

    /** A code that a till could read: an ISBN-13 or EAN with a right check digit (an ISBN-10 as its ISBN-13), else null. */
    public static function gtin(?string $code): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s\-–]+/u', '', (string) $code));
        $check = fn (string $twelve) => (10 - array_sum(array_map(fn (string $d, int $i) => (int) $d * ($i % 2 ? 3 : 1), str_split($twelve), array_keys(str_split($twelve)))) % 10) % 10;

        if (preg_match('/^\d{9}[\dX]$/', $code)) {
            $sum = 0;
            foreach (str_split($code) as $i => $d) {
                $sum += (10 - $i) * ($d === 'X' ? 10 : (int) $d);
            }

            return $sum % 11 === 0 ? '978'.substr($code, 0, 9).$check('978'.substr($code, 0, 9)) : null;
        }

        return preg_match('/^\d{13}$/', $code) && ! preg_match('/^(\d)\1+$/', $code) && $check(substr($code, 0, 12)) === (int) $code[12] ? $code : null;
    }

    private static function e(string $value): string
    {
        // XML 1.0 has no place for control characters, and one of them would spoil the whole file
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
