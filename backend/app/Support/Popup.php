<?php

namespace App\Support;

/**
 * The store's first-visit popup (assets/js/offer.js), in two styles:
 * - "photo": one product with its photo, its price and its old price, all read from the product itself. The price the order
 *   charges is that product's price, so the popup never promises a price the bag does not apply.
 * - "list": a title and 1 to 6 short lines the admin writes (free text: the dashboard warns they must match real prices).
 * Stored in settings.popup; null means the default below, which is the popup the store had before this setting existed.
 * `version` changes whenever the content changes, so a visitor who closed one popup sees the next one.
 */
class Popup
{
    public const STYLES = ['photo', 'list'];

    public const MAX_LINES = 6;

    public static function defaults(): array
    {
        return [
            'on' => true,
            'style' => 'photo',
            'product' => 'set-rose-letter',
            'title' => ['ar' => '', 'en' => ''],
            'lines' => ['ar' => [], 'en' => []],
            'cta' => ['ar' => '', 'en' => ''],
            'link' => '',
            'start' => null,
            'end' => null,
        ];
    }

    /** Stored value (or null) -> the full shape, unknown keys dropped. */
    public static function normalize(mixed $stored): array
    {
        $d = self::defaults();
        $s = is_array($stored) ? $stored : [];
        $pair = fn ($v, $fallback) => [
            'ar' => is_array($v) && is_string($v['ar'] ?? null) ? $v['ar'] : $fallback['ar'],
            'en' => is_array($v) && is_string($v['en'] ?? null) ? $v['en'] : $fallback['en'],
        ];
        $lines = fn ($v) => array_values(array_slice(array_filter(is_array($v) ? $v : [], fn ($l) => is_string($l) && trim($l) !== ''), 0, self::MAX_LINES));
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return [
            'on' => (bool) ($s['on'] ?? $d['on']),
            'style' => in_array($s['style'] ?? null, self::STYLES, true) ? $s['style'] : $d['style'],
            'product' => is_string($s['product'] ?? null) && preg_match('/^[a-z0-9-]{1,60}$/', $s['product']) ? $s['product'] : $d['product'],
            'title' => $pair($s['title'] ?? null, $d['title']),
            'lines' => ['ar' => $lines($s['lines']['ar'] ?? []), 'en' => $lines($s['lines']['en'] ?? [])],
            'cta' => $pair($s['cta'] ?? null, $d['cta']),
            'link' => is_string($s['link'] ?? null) && self::linkOk($s['link']) ? $s['link'] : '',
            'start' => $date($s['start'] ?? null),
            'end' => $date($s['end'] ?? null),
        ];
    }

    /** What the store reads (catalog settings.popup): the full shape plus its version. */
    public static function forStore(mixed $stored): array
    {
        $p = self::normalize($stored);

        return $p + ['version' => substr(sha1(json_encode($p, JSON_UNESCAPED_UNICODE)), 0, 10)];
    }

    /** A page of the store (/…, #…, ?…) or an https address. */
    public static function linkOk(string $link): bool
    {
        return $link === '' || (mb_strlen($link) <= 300 && preg_match('~^(https://[^\s<>"]+|/(?!/)[^\s<>"]*|[#?][^\s<>"]*)$~u', $link) === 1); // never //host
    }
}
