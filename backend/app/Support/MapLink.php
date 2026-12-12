<?php

namespace App\Support;

/**
 * The delivery place on the map, kept as one Google Maps link (`orders.map_url`). The customer
 * either lets the browser fill in where they are, or pastes what Google Maps shares (a link, a link inside a
 * sentence, or plain coordinates). Only Google's own addresses over https are kept: staff open these links.
 */
final class MapLink
{
    public const MAX = 500;

    private const HOSTS = '/^(?:(?:www\.|maps\.)?google\.(?:com|com\.eg|[a-z]{2}|co\.[a-z]{2}|com\.[a-z]{2})|maps\.app\.goo\.gl|goo\.gl|g\.co)$/';

    /** The link to keep, or null when the text holds no Google Maps place. */
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || mb_strlen($value) > 2000) {
            return null;
        }

        if (preg_match('/^\(?\s*(-?\d{1,2}(?:\.\d+)?)\s*[,،]\s*(-?\d{1,3}(?:\.\d+)?)\s*\)?$/u', $value, $m)) {
            return self::fromPoint((float) $m[1], (float) $m[2]);
        }

        if (! preg_match('~https?://[^\s<>"\'\\\\]+~i', $value, $m)) {
            return null;
        }

        $url = preg_replace('~^http://~i', 'https://', rtrim($m[0], '.,،)'));
        $parts = parse_url((string) $url);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '/';

        if (! preg_match(self::HOSTS, $host) || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }
        // google.com is more than maps (its /url?q= sends visitors anywhere), and goo.gl shortened any address.
        $isMap = match (true) {
            $host === 'maps.app.goo.gl', str_starts_with($host, 'maps.') => true,
            $host === 'g.co' => str_starts_with($path, '/kgs/'),
            default => $path === '/maps' || str_starts_with($path, '/maps/') || str_starts_with($path, '/maps?'),
        };

        return $isMap && strlen($url) <= self::MAX ? $url : null;
    }

    private static function fromPoint(float $lat, float $lng): ?string
    {
        if (abs($lat) > 90 || abs($lng) > 180 || ($lat === 0.0 && $lng === 0.0)) {
            return null;
        }

        return 'https://www.google.com/maps?q='.rtrim(rtrim(number_format($lat, 6, '.', ''), '0'), '.')
            .','.rtrim(rtrim(number_format($lng, 6, '.', ''), '0'), '.');
    }
}
