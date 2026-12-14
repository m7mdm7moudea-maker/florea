<?php

namespace App\Services\Family;

use App\Services\CatalogExporter;
use Carbon\CarbonImmutable;

/**
 * What this store may show right now: the copy after this store's own switch, each part's switch, the dates and the 24-hour
 * rule. The static store reads it from GET /api/family, and StorePages writes /family/ from it, so both say the same.
 */
class FamilyView
{
    public function __construct(private FamilySnapshot $snapshot, private CatalogExporter $catalog) {}

    /**
     * Pieces like this one, from its own shop, as the hub chose them: never the piece itself, another piece of the same scene or one that
     * is sold out. This store's own are worked out on the page, from the catalog that is there.
     *
     * @return array{similar?: list<array>}
     */
    private static function similar(array $layer, array $scene): array
    {
        $not = array_map(fn ($x) => $x['product']['id'], array_filter($scene, fn ($x) => $x['shop'] === $layer['shop']));
        $out = [];
        foreach ($layer['similar'] ?? [] as $p) {
            if ($p['available'] && ! in_array($p['id'], $not, true)) {
                $out[$p['id']] ??= $p;
            }
        }

        return count($out) < 2 ? [] : ['similar' => array_slice(array_values($out), 0, FamilyShape::SIMILAR)];
    }

    /** @return array<string, mixed> {on: false} when there is nothing to show */
    public function forStore(): array
    {
        $s = $this->snapshot->current();
        if ($s === null) {
            return ['on' => false];
        }
        $me = FamilyShops::me();
        $shops = array_values(array_filter($s['shops'], fn ($x) => $x['id'] !== $me));
        $own = array_column($this->catalog->toArray()['products'], null, 'id');
        $sibling = fn (array $i) => $i['shop'] !== $me && $i['product']['available'] && $this->fresh($i);

        $matches = ['product' => (object) [], 'category' => (object) [], 'any' => null];
        foreach ($s['matches']['enabled'] ? $s['matches']['items'] : [] as $m) {
            if ($m['on_shop'] !== $me || ! $sibling($m)) {
                continue;
            }
            $card = ['shop' => $m['shop'], 'label' => $m['label'], 'note' => $m['note'], 'product' => $m['product']];
            if ($m['on_type'] === 'any') {
                $matches['any'] ??= $card;
            } else {
                $matches[$m['on_type']]->{$m['on_ref']} ??= $card; // the first one wins: one card on a page
            }
        }

        $campaign = null;
        $c = $s['campaign'];
        if ($c['enabled'] && $c['title'] !== null && self::within($c)) {
            $mine = array_values(array_filter(array_map(fn ($p) => $p['shop'] === $me && isset($own[$p['product']['id']]) ? $p['product']['id'] : null, $c['picks'])));
            $theirs = array_values(array_map(fn ($p) => ['shop' => $p['shop'], 'product' => $p['product']], array_filter($c['picks'], $sibling)));
            if ($mine !== [] || $theirs !== []) {
                $campaign = ['slug' => $c['slug'], 'title' => $c['title'], 'blurb' => $c['blurb'], 'ends_at' => $c['ends_at'], 'own' => $mine, 'picks' => $theirs];
            }
        }

        $offers = $s['offers']['enabled'] ? array_filter($s['offers']['items'], fn ($o) => $o['enabled'] && self::within($o)) : [];
        $bundles = [];
        foreach ($s['bundles']['enabled'] ? $s['bundles']['items'] : [] as $b) {
            if (! $b['enabled'] || ! self::within($b)) {
                continue;
            }
            $parts = array_map(fn ($p) => $this->part($p, $own), $b['parts']);
            usort($parts, fn ($x, $y) => ($y['shop'] === $me) <=> ($x['shop'] === $me)); // this store's own part first
            $offer = collect($offers)->firstWhere('id', $b['offer_id']);
            $bundles[] = ['id' => $b['id'], 'slug' => $b['slug'], 'title' => $b['title'], 'blurb' => $b['blurb'], 'parts' => $parts,
                'offer' => $offer ? ['title' => $offer['title'], 'terms' => $offer['terms']] : null];
        }

        $looks = [];
        foreach ($s['looks']['enabled'] ?? false ? $s['looks']['items'] : [] as $l) {
            if (! $l['enabled'] || ! self::within($l) || ($files = FamilyLooks::files($l['slug'])) === null) {
                continue;
            }
            $layers = [];
            foreach ($l['layers'] as $x) {
                // a piece that is off, gone or not heard of for a day stays in the picture, and is simply not answering
                if (! $x['enabled'] || ($files['layers'][$x['key']]['shop'] ?? null) !== $x['shop']) {
                    continue;
                }
                if ($x['shop'] === $me) {
                    if ($o = $own[$x['product']['id']] ?? null) {
                        $layers[] = ['key' => $x['key'], 'shop' => $me, 'id' => $o['id'], 'cat' => $o['cat']];
                    }
                } elseif ($sibling($x)) {
                    $layers[] = ['key' => $x['key'], 'shop' => $x['shop'], 'product' => $x['product']] + self::similar($x, $l['layers']);
                }
            }
            if (count($layers) > 1) {
                $looks[] = ['slug' => $l['slug'], 'title' => $l['title'], 'alt' => $files['alt'], 'width' => $files['width'], 'height' => $files['height'], 'v' => $files['v'], 'layers' => $layers]
                    // a look of one moment is given as it always was
                    + ($files['frames'] === [] ? [] : ['label' => $files['label'], 'frames' => $files['frames']]);
            }
        }

        // a copy kept from before the switch has none: hidden
        $home = ($s['home']['enabled'] ?? false) && in_array($me, $s['home']['shops_shown_on'], true);
        $out = [
            'on' => true,
            'shops' => $shops,
            // the shared section at the end of the home page: the look or the campaign, then the strip
            'home' => $home,
            'strip' => $home && $s['strip']['enabled'] && in_array($me, $s['strip']['shops_shown_on'], true) && $shops !== [] ? ['title' => $s['strip']['title']] : null,
            'matches' => $matches,
            'campaign' => $campaign,
            'bundles' => $bundles,
            'looks' => $looks,
            // a customer may have a code for this store: the bag shows its field
            'redeem' => FamilyToken::ready() && collect($offers)->contains('redeem_shop', $me),
        ];
        $empty = $out['strip'] === null && $campaign === null && $bundles === [] && $looks === [] && ! $out['redeem'] && $matches['any'] === null && (array) $matches['product'] === [] && (array) $matches['category'] === [];

        return $empty ? ['on' => false] : $out;
    }

    /** Both ends count, compared as moments in time. */
    public static function within(array $r): bool
    {
        $now = CarbonImmutable::now();

        return (($r['starts_at'] ?? null) === null || $now->gte(CarbonImmutable::parse($r['starts_at'])))
            && (($r['ends_at'] ?? null) === null || $now->lte(CarbonImmutable::parse($r['ends_at'])));
    }

    /** A sibling's product is shown only while the hub has read it from its shop within a day. A campaign pick may come without the time. */
    private function fresh(array $item): bool
    {
        if (! array_key_exists('product_refreshed_at', $item)) {
            return true;
        }

        return $item['product_refreshed_at'] !== null
            && CarbonImmutable::parse($item['product_refreshed_at'])->gte(CarbonImmutable::now()->subHours((int) config('family.max_age_hours')));
    }

    /** `ok` false: the part is named but has no price, and the set has no sum (nor has a set with a price on request: ok, price null). This store's own part takes today's price from its own catalog. */
    private function part(array $p, array $own): array
    {
        if ($p['shop'] === FamilyShops::me()) {
            $o = $own[$p['product']['id'] ?? ''] ?? null;
            $product = $o ? ['id' => $o['id'], 'title' => ['ar' => $o['ar'], 'en' => $o['en']], 'image' => $o['images'][0], 'price' => $o['price']]
                : ($p['product'] ? ['price' => null] + $p['product'] : null);

            return ['shop' => $p['shop'], 'qty' => $p['qty'], 'ok' => $o !== null, 'product' => $product];
        }
        $ok = $p['product'] !== null && $p['product']['available'] && $this->fresh($p);

        return ['shop' => $p['shop'], 'qty' => $p['qty'], 'ok' => $ok, 'product' => $p['product'] && ! $ok ? ['price' => null, 'old_price' => null] + $p['product'] : $p['product']];
    }
}
