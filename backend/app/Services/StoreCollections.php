<?php

namespace App\Services;

/**
 * The store's listing pages, from the dashboard's catalog and data/collections.json:
 *
 * - `collections/{category id}/`: one per category that shows at least one product
 * - `collections/{family slug}/`: the menu's shelves that join several categories («كروشيه», «هدايا وبوكسات»)
 * - `occasions/{occasion id}/`: the products whose own Arabic name or description names the occasion
 *   (so a product joins or leaves an occasion page when its text is edited in the dashboard)
 *
 * Each page has its own title, description, heading and opening text in data/collections.json. A category added
 * later in the dashboard gets a plain text made from its name until it has an entry there.
 * StorePages writes the pages; scripts/build-pages.mjs links to them with the same rules.
 */
class StoreCollections
{
    public const COLLECTIONS = 'collections';

    public const OCCASIONS = 'occasions';

    /**
     * @param  array<string, mixed>  $data  catalog as CatalogExporter gives it
     * @return list<array{kind: string, slug: string, path: string, cats: list<string>, products: list<array<string, mixed>>, ar: array<string, string>, en: array<string, string>, name: array{ar: string, en: string}}>
     */
    public function all(array $data): array
    {
        $rules = (array) config('florea.collections');
        $texts = $rules['collections'] ?? [];
        $byCat = [];
        foreach ($data['products'] as $p) {
            $byCat[$p['cat']][] = $p;
        }
        $out = [];

        foreach ($data['categories'] as $c) {
            if (empty($byCat[$c['id']])) {
                continue;
            }
            $out[] = $this->entry(self::COLLECTIONS, $c['id'], [$c['id']], $byCat[$c['id']], $texts[$c['id']] ?? null, ['ar' => $c['ar'], 'en' => $c['en']]);
        }

        foreach ($rules['families'] ?? [] as $slug => $family) {
            // in the dashboard's category order, like the shop's own shelf
            $cats = array_values(array_filter(array_column($data['categories'], 'id'), fn ($id) => in_array($id, $family['cats'], true) && ! empty($byCat[$id])));
            if ($cats === [] || empty($texts[$slug]) || isset($byCat[$slug])) {
                continue;
            }
            $products = array_merge(...array_map(fn ($id) => $byCat[$id], $cats));
            $out[] = $this->entry(self::COLLECTIONS, $slug, $cats, $products, $texts[$slug], ['ar' => $texts[$slug]['ar']['h1'], 'en' => $texts[$slug]['en']['h1']]);
        }

        $min = (int) ($rules['minOccasionProducts'] ?? 3);
        foreach ($data['occasions'] as $o) {
            $rule = $rules['occasions'][$o['id']] ?? null;
            if (! $rule) {
                continue;
            }
            $products = array_values(array_filter($data['products'], fn ($p) => self::says($p, $rule['match'])));
            if (count($products) >= $min) {
                $out[] = $this->entry(self::OCCASIONS, $o['id'], [], $products, $rule, ['ar' => $rule['ar']['h1'], 'en' => $rule['en']['h1']]);
            }
        }

        return $out;
    }

    /** The public path of a category's page: its id is its slug. */
    public static function categoryPath(string $id): string
    {
        return self::COLLECTIONS.'/'.$id.'/';
    }

    /** @param list<string> $phrases Arabic words that name an occasion */
    public static function says(array $product, array $phrases): bool
    {
        $text = self::plain($product['ar'].' '.$product['dAr']);
        foreach ($phrases as $phrase) {
            if (str_contains($text, self::plain($phrase))) {
                return true;
            }
        }

        return false;
    }

    /** Arabic without its marks, so «تخرّج» and «تخرج» are the same word. Same rule as plain() in scripts/build-pages.mjs. */
    private static function plain(string $text): string
    {
        return (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text);
    }

    /**
     * @param  list<string>  $cats
     * @param  list<array<string, mixed>>  $products
     * @param  array<string, mixed>|null  $texts
     * @param  array{ar: string, en: string}  $name
     */
    private function entry(string $kind, string $slug, array $cats, array $products, ?array $texts, array $name): array
    {
        return [
            'kind' => $kind,
            'slug' => $slug,
            'path' => $kind.'/'.$slug.'/',
            'cats' => $cats,
            'products' => $products,
            'name' => $name,
            'ar' => $texts['ar'] ?? $this->plainTexts($name['ar'], $products, 'ar'),
            'en' => $texts['en'] ?? $this->plainTexts($name['en'], $products, 'en'),
        ];
    }

    /**
     * A category that has no text of its own yet: only what the catalog itself says.
     *
     * @param  list<array<string, mixed>>  $products
     * @return array<string, string>
     */
    private function plainTexts(string $name, array $products, string $lang): array
    {
        $brand = (string) config("florea.brand_{$lang}");
        $some = implode($lang === 'ar' ? '، ' : ', ', array_slice(array_column($products, $lang), 0, 3));

        return $lang === 'ar' ? [
            'title' => "{$name} هاند ميد | {$brand}",
            'description' => "{$name} من فلوريا: {$some}. كل قطعة بتتعمل بالإيد حسب الطلب.",
            'h1' => $name,
            'h2' => 'اختار اللي يعجبك',
            'intro' => "كل اللي عندنا في «{$name}»، ومنه: {$some}. كل قطعة بتتعمل بالإيد لما تطلبها، وتقدر تختار ألوانها وتكتب كلام الكارت.",
        ] : [
            'title' => "Handmade {$name} | {$brand}",
            'description' => "{$name} by Floréa: {$some}. Every piece is made by hand to order.",
            'h1' => $name,
            'h2' => 'Choose what you like',
            'intro' => "Everything we have in “{$name}”, including: {$some}. Each piece is made by hand when you order it, and you can choose its colours and write the card.",
        ];
    }
}
