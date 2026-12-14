<?php

namespace App\Services\Family;

use Carbon\CarbonImmutable;

/**
 * The contract's snapshot, read carefully: wrong outside (a missing part, a wrong type) refuses the whole answer; a single item
 * that is not usable (a link that is not its shop's own, a product without a price) is dropped. Nothing else is kept, so a field
 * the hub adds later can never reach a page by accident.
 */
class FamilyShape
{
    public const KINDS = ['book', 'wear', 'handmade', 'wood'];

    public const SIMILAR = 6;

    public const SECTIONS = ['strip', 'matches', 'campaign', 'bundles', 'offers'];

    public static function snapshot(array $raw): ?array
    {
        if (! is_int($raw['version'] ?? null) || $raw['version'] < 0 || ! is_array($raw['shops'] ?? null)) {
            return null;
        }
        foreach (self::SECTIONS as $part) {
            if (! is_array($raw[$part] ?? null) || ! is_bool($raw[$part]['enabled'] ?? null)) {
                return null;
            }
        }
        foreach (['matches' => 'items', 'bundles' => 'items', 'offers' => 'items', 'campaign' => 'picks'] as $part => $list) {
            if (! is_array($raw[$part][$list] ?? null)) {
                return null;
            }
        }
        $c = $raw['campaign'];
        // came later than the rest: a hub that does not have it yet is still understood
        $looks = is_array($raw['looks'] ?? null) ? $raw['looks'] : [];

        return [
            'version' => $raw['version'],
            'published_at' => self::date($raw['published_at'] ?? null),
            'shops' => self::each($raw['shops'], self::shop(...)),
            // so did the switch of the shared section at the end of the home page: without it the section is hidden
            'home' => ['enabled' => ($raw['home']['enabled'] ?? null) === true, 'shops_shown_on' => array_values(array_filter((array) ($raw['home']['shops_shown_on'] ?? []), FamilyShops::known(...)))],
            'strip' => [
                'enabled' => $raw['strip']['enabled'],
                'shops_shown_on' => array_values(array_filter((array) ($raw['strip']['shops_shown_on'] ?? []), FamilyShops::known(...))),
                'title' => self::text($raw['strip']['title'] ?? null) ?? ['ar' => 'عائلة متاجرنا', 'en' => 'Our family of shops'],
            ],
            'matches' => ['enabled' => $raw['matches']['enabled'], 'items' => self::each($raw['matches']['items'], self::match(...))],
            'campaign' => [
                'enabled' => $c['enabled'] && self::datesOk($c),
                'slug' => self::slug($c['slug'] ?? null),
                'title' => self::text($c['title'] ?? null),
                'blurb' => self::text($c['blurb'] ?? null),
                'starts_at' => self::date($c['starts_at'] ?? null),
                'ends_at' => self::date($c['ends_at'] ?? null),
                'picks' => self::each($c['picks'], fn (array $p) => self::pick($p)),
            ],
            'bundles' => ['enabled' => $raw['bundles']['enabled'], 'items' => self::each($raw['bundles']['items'], self::bundle(...))],
            'offers' => ['enabled' => $raw['offers']['enabled'], 'items' => self::each($raw['offers']['items'], self::offer(...))],
            'looks' => ['enabled' => ($looks['enabled'] ?? null) === true, 'items' => self::each((array) ($looks['items'] ?? []), self::look(...))],
        ];
    }

    /** A product as the shops' feeds describe it, or null when it is not one this store may show. */
    public static function product(mixed $p, string $shop): ?array
    {
        if (! is_array($p) || ! self::id($p['id'] ?? null) || ($title = self::text($p['title'] ?? null)) === null) {
            return null;
        }
        $url = is_array($p['url'] ?? null) ? $p['url'] : [];
        $en = $url['en'] ?? $url['ar'] ?? null;
        if (! FamilyShops::owns($shop, $url['ar'] ?? null) || ! FamilyShops::owns($shop, $en) || ! FamilyShops::owns($shop, $p['image'] ?? null)) {
            return null;
        }
        // null is a price too: "on request" (some of Sumu's pieces)
        $price = $p['price'] ?? null;
        if (! array_key_exists('price', $p) || ($price !== null && ! self::money($price))) {
            return null;
        }
        $old = $p['old_price'] ?? null;

        return [
            'id' => (string) $p['id'],
            'title' => $title,
            'url' => ['ar' => $url['ar'], 'en' => $en],
            'image' => $p['image'],
            'price' => $price,
            'old_price' => $price !== null && self::money($old) && $old > $price ? $old : null,
            'currency' => 'EGP',
            'available' => ($p['available'] ?? null) === true,
            'category' => ['id' => self::id($p['category']['id'] ?? null) ? (string) $p['category']['id'] : '', 'title' => self::text($p['category']['title'] ?? null) ?? ['ar' => '', 'en' => '']],
        ] + self::more($p, $shop);
    }

    /** What came to the feeds later: the kind of product, its photos with their sizes, and a few facts. Each is there only when it says something usable. */
    private static function more(array $p, string $shop): array
    {
        $side = fn (mixed $v) => is_int($v) && $v > 0 && $v <= 20000 ? $v : null;
        $one = fn (mixed $i) => is_array($i) && FamilyShops::owns($shop, $i['src'] ?? null) ? ['src' => $i['src'], 'w' => $side($i['w'] ?? null), 'h' => $side($i['h'] ?? null)] : null;
        $images = self::each(is_array($p['images'] ?? null) ? $p['images'] : [], fn (array $i) => ($small = $one($i)) ? $small + ['full' => $one($i['full'] ?? null) ?? $small] : null);
        $facts = array_values(array_filter(array_map(self::text(...), array_values(is_array($p['facts'] ?? null) ? $p['facts'] : []))));

        return array_filter([
            'kind' => in_array($p['kind'] ?? null, self::KINDS, true) ? $p['kind'] : null,
            'images' => array_slice($images, 0, 5),
            'facts' => array_map(fn ($f) => ['ar' => mb_substr($f['ar'], 0, 80), 'en' => mb_substr($f['en'], 0, 80)], array_slice($facts, 0, 3)),
        ]);
    }

    private static function shop(array $s): ?array
    {
        $id = $s['id'] ?? null;
        if (! FamilyShops::known($id)) {
            return null;
        }
        $name = self::text($s['name'] ?? null) ?? ['ar' => FamilyShops::name($id), 'en' => FamilyShops::name($id)];

        // its address is the one fixed in this store's code, whatever the snapshot says
        return ['id' => $id, 'name' => $name, 'tagline' => self::text($s['tagline'] ?? null) ?? ['ar' => '', 'en' => ''], 'url' => FamilyShops::url($id),
            'logo' => FamilyShops::owns($id, $s['logo'] ?? null) ? $s['logo'] : null];
    }

    private static function match(array $m): ?array
    {
        $shop = $m['product']['shop'] ?? null;
        $type = $m['on_type'] ?? null;
        $ref = $m['on_ref'] ?? null;
        if (! is_int($m['id'] ?? null) || ! FamilyShops::known($m['on_shop'] ?? null) || ! FamilyShops::known($shop) || ! in_array($type, ['product', 'category', 'any'], true)
            || ($type !== 'any' && ! self::id($ref)) || ($product = self::product($m['product'], $shop)) === null) {
            return null;
        }

        return ['id' => $m['id'], 'on_shop' => $m['on_shop'], 'on_type' => $type, 'on_ref' => $type === 'any' ? null : (string) $ref,
            'label' => self::text($m['label'] ?? null), 'note' => self::text($m['note'] ?? null),
            'shop' => $shop, 'product' => $product, 'product_refreshed_at' => self::date($m['product_refreshed_at'] ?? null)];
    }

    /** {shop, product[, product_refreshed_at]}: a campaign pick, and a bundle part with its qty. */
    private static function pick(array $p): ?array
    {
        $shop = $p['shop'] ?? null;
        if (! FamilyShops::known($shop) || ($product = self::product($p['product'] ?? null, $shop)) === null) {
            return null;
        }

        return ['shop' => $shop, 'product' => $product]
            + (array_key_exists('product_refreshed_at', $p) ? ['product_refreshed_at' => self::date($p['product_refreshed_at'])] : []);
    }

    private static function bundle(array $b): ?array
    {
        $title = self::text($b['title'] ?? null);
        $slug = self::slug($b['slug'] ?? null);
        if (! self::datesOk($b) || ! is_int($b['id'] ?? null) || $title === null || $slug === null || ! is_array($b['parts'] ?? null) || count($b['parts']) > 3) {
            return null;
        }
        $parts = [];
        foreach ($b['parts'] as $p) {
            $qty = is_array($p) ? ($p['qty'] ?? 1) : null;
            // a part that cannot be shown keeps its place, so the page knows the set is not complete and gives no sum
            if (! is_array($p) || ! FamilyShops::known($p['shop'] ?? null) || ! is_int($qty) || $qty < 1 || $qty > 20) {
                return null;
            }
            $parts[] = ['shop' => $p['shop'], 'qty' => $qty, 'product' => self::product($p['product'] ?? null, $p['shop']), 'product_refreshed_at' => self::date($p['product_refreshed_at'] ?? null)];
        }

        return $parts === [] ? null : [
            'id' => $b['id'], 'slug' => $slug, 'revision' => (int) ($b['revision'] ?? 1), 'enabled' => ($b['enabled'] ?? true) === true,
            'title' => $title, 'blurb' => self::text($b['blurb'] ?? null),
            'starts_at' => self::date($b['starts_at'] ?? null), 'ends_at' => self::date($b['ends_at'] ?? null),
            'parts' => $parts, 'offer_id' => is_int($b['offer_id'] ?? null) ? $b['offer_id'] : null,
        ];
    }

    /** The feed's product does not name its shop: when the hub does not either, it is the one the product's address belongs to. */
    private static function look(array $l): ?array
    {
        $title = self::text($l['title'] ?? null);
        $slug = self::slug($l['slug'] ?? null);
        if (! self::datesOk($l) || $title === null || $slug === null || ! is_array($l['layers'] ?? null)) {
            return null;
        }

        return ['slug' => $slug, 'enabled' => ($l['enabled'] ?? null) === true, 'title' => $title,
            'starts_at' => self::date($l['starts_at'] ?? null), 'ends_at' => self::date($l['ends_at'] ?? null),
            'layers' => self::each($l['layers'], function (array $x): ?array {
                $said = $x['product']['shop'] ?? $x['shop'] ?? null;
                $shop = collect(FamilyShops::known($said) ? [$said] : FamilyShops::ids())->first(fn ($id) => self::product($x['product'] ?? null, $id) !== null);

                return $shop === null || self::slug($x['key'] ?? null) === null ? null : ['key' => $x['key'], 'enabled' => ($x['enabled'] ?? null) === true, 'shop' => $shop,
                    'product' => self::product($x['product'], $shop), 'product_refreshed_at' => self::date($x['product_refreshed_at'] ?? null)]
                    + (is_array($x['similar'] ?? null) ? ['similar' => self::each($x['similar'], fn (array $p) => self::product($p, $shop))] : []);
            })];
    }

    private static function offer(array $o): ?array
    {
        $terms = self::terms($o);
        if (! self::datesOk($o) || ! is_int($o['id'] ?? null) || $terms === null || ! FamilyShops::known($o['redeem_shop'] ?? null) || ! in_array($o['issue_on'] ?? null, ['placed', 'delivered'], true)
            || ! self::money($o['source_min_spend'] ?? null) || ! is_int($o['token_ttl_days'] ?? null) || $o['token_ttl_days'] < 1) {
            return null;
        }

        return $terms + [
            'id' => $o['id'], 'enabled' => ($o['enabled'] ?? false) === true,
            'past_revisions' => self::each((array) ($o['past_revisions'] ?? []), self::terms(...)),
            'issuer_shops' => array_values(array_filter((array) ($o['issuer_shops'] ?? []), FamilyShops::known(...))),
            'redeem_shop' => $o['redeem_shop'], 'issue_on' => $o['issue_on'], 'source_min_spend' => $o['source_min_spend'],
            'starts_at' => self::date($o['starts_at'] ?? null), 'ends_at' => self::date($o['ends_at'] ?? null), 'token_ttl_days' => $o['token_ttl_days'],
            'title' => self::text($o['title'] ?? null) ?? ['ar' => 'هدية من عائلة متاجرنا', 'en' => 'A gift from our family of shops'],
            'terms' => self::text($o['terms'] ?? null) ?? ['ar' => '', 'en' => ''],
        ];
    }

    /** What a code of one revision is worth: {revision, benefit, redeem_min_spend}. */
    private static function terms(array $r): ?array
    {
        $b = is_array($r['benefit'] ?? null) ? $r['benefit'] : [];
        $type = $b['type'] ?? null;
        $value = $b['value'] ?? null;
        $max = $b['max_discount'] ?? null;
        $gift = self::text($b['gift_label'] ?? null);
        $ok = match ($type) {
            'fixed' => self::money($value) && $value > 0,
            'percent' => self::money($value) && $value > 0 && $value <= 100 && ($max === null || self::money($max)),
            'gift' => $gift !== null,
            default => false,
        };
        if (! $ok || ! is_int($r['revision'] ?? null) || ! self::money($r['redeem_min_spend'] ?? null)) {
            return null;
        }

        return ['revision' => $r['revision'], 'redeem_min_spend' => $r['redeem_min_spend'],
            'benefit' => ['type' => $type, 'value' => $type === 'gift' ? null : $value, 'max_discount' => $type === 'percent' ? $max : null, 'gift_label' => $type === 'gift' ? $gift : null]];
    }

    /** @return list<array<string, mixed>> */
    private static function each(array $items, callable $read): array
    {
        return array_values(array_filter(array_map(fn ($i) => is_array($i) ? $read($i) : null, $items)));
    }

    /** {ar, en}: plain text only (it is escaped where it is shown). No English means the Arabic. A plain string is the Arabic. */
    public static function text(mixed $v): ?array
    {
        $v = is_string($v) ? ['ar' => $v] : $v;
        $ar = is_array($v) && is_string($v['ar'] ?? null) ? trim($v['ar']) : '';
        $en = is_array($v) && is_string($v['en'] ?? null) ? trim($v['en']) : '';
        $ar = $ar !== '' ? $ar : $en;

        return $ar === '' ? null : ['ar' => mb_substr($ar, 0, 600), 'en' => mb_substr($en !== '' ? $en : $ar, 0, 600)];
    }

    private static function id(mixed $v): bool
    {
        return (is_string($v) || is_int($v)) && preg_match('/^[^\s<>"\'\\\\]{1,120}$/u', (string) $v) === 1;
    }

    private static function slug(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^[a-z0-9-]{1,80}$/', $v) ? $v : null;
    }

    private static function money(mixed $v): bool
    {
        return (is_int($v) || is_float($v)) && $v >= 0 && $v <= 1_000_000;
    }

    /** A start or an end that is there but cannot be read must not become "no limit". */
    private static function datesOk(array $r): bool
    {
        foreach (['starts_at', 'ends_at'] as $k) {
            if (($r[$k] ?? null) !== null && self::date($r[$k]) === null) {
                return false;
            }
        }

        return true;
    }

    /** ISO-8601 with its offset, kept as it came; null when it is not a date. */
    private static function date(mixed $v): ?string
    {
        if (! is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}T/', $v) !== 1) {
            return null;
        }
        try {
            return CarbonImmutable::parse($v)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }
}
