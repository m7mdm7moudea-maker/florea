<?php

namespace App\Services\Family;

use App\Services\CatalogExporter;
use App\Services\StorePages;
use Carbon\CarbonImmutable;

/** This store's products in the shape the three shops agreed on. Built from the public catalog, so a hidden product is never here. */
class FamilyFeed
{
    public const LIMIT = 50;

    public function __construct(private CatalogExporter $catalog, private StorePages $pages) {}

    /** @param list<string>|null $ids */
    public function toArray(string $q = '', ?array $ids = null, int $limit = self::LIMIT): array
    {
        $data = $this->catalog->toArray();
        $categories = array_column($data['categories'], null, 'id');
        $words = preg_split('/\s+/u', self::plain($q), -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($data['products'] as $p) {
            $c = $categories[$p['cat']];
            if ($ids !== null && ! in_array($p['id'], $ids, true)) {
                continue;
            }
            $text = self::plain("{$p['id']} {$p['ar']} {$p['en']} {$c['ar']} {$c['en']}");
            foreach ($words as $w) {
                if (! str_contains($text, $w)) {
                    continue 2;
                }
            }
            $out[] = [
                'id' => $p['id'],
                'title' => ['ar' => $p['ar'], 'en' => $p['en'] ?: $p['ar']],
                'url' => ['ar' => $this->pages->url($p['id']), 'en' => $this->pages->url($p['id'], 'en')],
                'image' => $this->image($p['images'][0]),
                'price' => $p['price'],
                'old_price' => $p['old'] !== null && $p['old'] > $p['price'] ? $p['old'] : null,
                'currency' => 'EGP',
                'available' => true,
                'category' => ['id' => $c['id'], 'title' => ['ar' => $c['ar'], 'en' => $c['en'] ?: $c['ar']]],
            ];
            if (count($out) >= max(1, min(self::LIMIT, $limit))) {
                break;
            }
        }

        return ['shop' => FamilyShops::me(), 'generated_at' => CarbonImmutable::now()->toIso8601String(), 'products' => $out];
    }

    /** The store's own photos have a 400px copy. An uploaded one is on this host, with its full address already. */
    private function image(string $src): string
    {
        $src = preg_replace('/^(assets\/img\/products\/.*)-800\.webp$/', '$1-400.webp', $src);

        return preg_match('#^https?://#i', $src) ? $src : rtrim((string) config('florea.store_url'), '/').'/'.ltrim($src, '/');
    }

    /** Arabic is typed many ways: without marks, and with one shape for أ إ آ, ى and ة. Same idea as the store's own search. */
    private static function plain(string $s): string
    {
        $s = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower($s));

        return strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
    }
}
