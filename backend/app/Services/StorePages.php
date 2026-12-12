<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Fmt;
use App\Support\IndexNow;
use RuntimeException;

/**
 * The store is static HTML, so search engines, chat previews and AI crawlers (none of which run its JavaScript) would
 * see an empty product page. This writes what they need next to the store's files, from the dashboard's catalog:
 *
 * - `products/{id}.html`: the real product page (product.html with the product's text, price, photos and meta tags in it)
 * - `products/sitemap.xml`, `products/llms.txt` and the IndexNow key, served from the root by .htaccess
 *
 * The whole folder is generated, so it is not in git. They are rebuilt on every deploy (`florea:build-pages`) and after
 * every catalog change in the dashboard (AppServiceProvider). A missing page falls back to product.html?id= (.htaccess).
 */
class StorePages
{
    public const FOLDER = 'products';

    /** Set in the old demo catalog: not a real number, so it is never published as a contact. */
    private const PLACEHOLDER_WHATSAPP = '201000000000';

    public function __construct(private CatalogExporter $catalog) {}

    /**
     * @param  string  $dir  folder that holds product.html
     * @return array{pages: int, removed: int, changed: list<string>} changed = public URLs that are new or different
     */
    public function build(string $dir): array
    {
        $data = $this->catalog->toArray();
        $template = @file_get_contents($dir.'/product.html');
        if ($template === false) {
            throw new RuntimeException("product.html not found in {$dir}");
        }
        $out = $dir.'/'.self::FOLDER;
        if (! is_dir($out) && ! mkdir($out, 0755) && ! is_dir($out)) {
            throw new RuntimeException("Cannot create {$out}");
        }

        $keep = $changed = [];
        foreach ($data['products'] as $product) {
            $keep[] = $product['id'].'.html';
            if ($this->write($out.'/'.$product['id'].'.html', $this->page($template, $product, $data, $dir))) {
                $changed[] = $this->url($product['id']);
            }
        }

        $removed = 0;
        foreach (glob($out.'/*.html') ?: [] as $file) {
            if (! in_array(basename($file), $keep, true)) {
                unlink($file);
                $removed++;
                $changed[] = $this->url(basename($file, '.html'));
            }
        }

        $this->write($out.'/sitemap.xml', $this->sitemap());
        $this->write($out.'/llms.txt', $this->llms($data, $dir));
        $this->write($out.'/indexnow.txt', IndexNow::key());

        return ['pages' => count($keep), 'removed' => $removed, 'changed' => $changed];
    }

    public function url(string $id): string
    {
        return $this->store().'/'.self::FOLDER.'/'.rawurlencode($id).'.html';
    }

    public function sitemap(): string
    {
        $ids = array_column($this->catalog->toArray()['products'], 'images', 'id');
        $dates = Product::query()->whereIn('id', array_keys($ids))->get(['id', 'updated_at'])->keyBy('id');
        $e = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n"
            .'  <url><loc>'.$e($this->store().'/').'</loc></url>'."\n";
        foreach ($ids as $id => $images) {
            $date = $dates[$id]->updated_at ?? null;
            $xml .= '  <url><loc>'.$e($this->url($id)).'</loc>'.($date ? '<lastmod>'.$date->toDateString().'</lastmod>' : '')
                .'<image:image><image:loc>'.$e($this->absolute($images[0])).'</image:loc></image:image></url>'."\n";
        }

        return $xml.'</urlset>'."\n";
    }

    /** @param array<string, mixed> $data catalog @param string $dir folder that holds index.html */
    public function llms(array $data, string $dir): string
    {
        $s = $data['settings'];
        $phone = preg_replace('/\D/', '', $s['whatsapp']);
        $out = [
            '# فلوريا (Floréa)', '',
            '> متجر مصري لورد الشنيل والهدايا الهاند ميد: بوكيهات، أباجورات ورد، براويز، كروشيه وعلب هدايا. كل قطعة بتتعمل بالإيد حسب الطلب، بالألوان وكلام الكارت اللي يختاره العميل.', '',
            '- الموقع: '.$this->store().'/',
            '- الاسم بيتكتب كمان: Floréa، Florea، Florea Handmade، فلوريا هاند ميد، فلوريا ورد، فلوريه، فلورية، فلورييا، فلورا هاند ميد، Floria Handmade.',
            '- الدولة: مصر. الأسعار بالجنيه المصري (EGP).',
            '- الطلب: من صفحة المنتج أو من «صمّم هديتك» في الرئيسية، والتأكيد على واتساب.',
            "- الدفع: عربون {$s['depositPercent']}% لتأكيد الطلب والباقي عند الاستلام.",
            '- الشحن: حسب المحافظة اللي بيختارها العميل وقت الطلب.',
            '- متابعة الطلب: '.$this->store().'/track.html',
        ];
        if ($phone !== '' && $phone !== self::PLACEHOLDER_WHATSAPP) {
            $out[] = '- واتساب: https://wa.me/'.$phone;
        }
        if ($s['instagram'] !== '') {
            $out[] = '- انستجرام: https://instagram.com/'.ltrim($s['instagram'], '@');
        }

        foreach ($data['categories'] as $category) {
            $own = array_filter($data['products'], fn ($p) => $p['cat'] === $category['id']);
            if ($own === []) {
                continue;
            }
            array_push($out, '', "## {$this->line($category['ar'])} ({$this->line($category['en'])})", '');
            foreach ($own as $p) {
                $out[] = "- [{$this->line($p['ar'])}]({$this->url($p['id'])}): {$p['price']} EGP"
                    .($p['old'] ? " (بدل {$p['old']})" : '').'. '.$this->line($p['dAr']);
            }
        }

        if ($faq = $this->faq($dir)) {
            array_push($out, '', '## أسئلة شائعة');
            foreach ($faq as [$question, $answer]) {
                array_push($out, '', "### {$question}", '', $answer);
            }
        }

        return implode("\n", $out)."\n";
    }

    /**
     * @param  array<string, mixed>  $p  product as the catalog exports it
     * @param  array<string, mixed>  $data  catalog
     */
    private function page(string $html, array $p, array $data, string $dir): string
    {
        $categories = array_column($data['categories'], null, 'id');
        $brand = (string) config('florea.brand_ar');
        $title = "{$p['ar']} | {$brand}";
        $url = $this->url($p['id']);
        $og = is_file("{$dir}/assets/img/og/{$p['id']}.jpg");
        $image = $og ? $this->store().'/assets/img/og/'.rawurlencode($p['id']).'.jpg' : $this->absolute($p['images'][0]);

        $meta = [
            'name="robots"' => 'index, follow, max-image-preview:large',
            'name="description"' => $p['dAr'],
            'property="og:title"' => $title,
            'property="og:description"' => $p['dAr'],
            'property="og:url"' => $url,
            'property="og:image"' => $image,
            'name="twitter:title"' => $title,
            'name="twitter:description"' => $p['dAr'],
            'name="twitter:image"' => $image,
        ];
        foreach ($meta as $attribute => $value) {
            $html = $this->swap($html, '/<meta '.preg_quote($attribute, '/').' content="[^"]*">/', "<meta {$attribute} content=\"".e($value).'">');
        }
        if (! $og) { // an uploaded photo has its own proportions
            $html = $this->swap($html, '/<meta property="og:image:width" content="[^"]*">\s*<meta property="og:image:height" content="[^"]*">\s*/', '');
        }

        $first = $p['images'][0];
        $html = $this->swap($html, '/<title>[^<]*<\/title>/', '<title>'.e($title).'</title>');
        $html = $this->swap($html, '/<link rel="canonical" href="[^"]*">/', '<link rel="canonical" href="'.e($url).'">');
        // the store's files sit one level up, so every relative link keeps working from there
        $html = $this->swap($html, '/<meta charset="utf-8">/', "<meta charset=\"utf-8\">\n<base href=\"../\">");
        // with a <base>, "#main" alone would point at the home page
        $html = $this->swap($html, '/(<a class="skip" href=")#main"/', '$1'.self::FOLDER.'/'.$p['id'].'.html#main"', true);
        $html = $this->swap($html, '/<\/head>/', '<link rel="preload" as="image" href="'.e($first).'" fetchpriority="high">'."\n"
            .'<script type="application/ld+json" id="ld-product">'.$this->json($this->productLd($p, $url, $brand))."</script>\n"
            .'<script type="application/ld+json">'.$this->json($this->breadcrumbLd($p, $categories[$p['cat']], $url, $brand))."</script>\n</head>");
        $html = $this->swap($html, '/<body class="pdp-page">/', '<body class="pdp-page" data-product="'.e($p['id']).'">');

        $view = ['p' => $p, 'categories' => $categories, 'deposit' => (int) $data['settings']['depositPercent'], 'related' => $this->related($p, $data['products'])];
        $html = $this->swap($html, '/<div class="wrap pdp-wrap" id="pdp"><\/div>/', '<div class="wrap pdp-wrap" id="pdp">'.view('store.product', $view)->render().'</div>');

        return $this->swap($html, '/<section class="section related-sec scallop-up" id="related" hidden>.*?<\/section>/s', view('store.related', $view)->render());
    }

    /** Same pick as related() in assets/js/product.js: the category first, then the most loved. */
    private function related(array $p, array $products): array
    {
        $same = array_filter($products, fn ($x) => $x['cat'] === $p['cat'] && $x['id'] !== $p['id']);
        $rest = array_filter($products, fn ($x) => $x['cat'] !== $p['cat']);
        usort($rest, fn ($a, $b) => $b['best'] <=> $a['best']);

        return array_slice([...$same, ...$rest], 0, 4);
    }

    /** @return array<string, mixed> */
    private function productLd(array $p, string $url, string $brand): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $p['ar'],
            'alternateName' => $p['en'],
            'description' => $p['dAr'],
            'url' => $url,
            'image' => array_map($this->absolute(...), $p['images']),
            'productID' => $p['id'],
            'sku' => $p['id'],
            'brand' => ['@type' => 'Brand', 'name' => $brand],
            'offers' => $p['price'] > 0 ? [
                '@type' => 'Offer',
                'url' => $url,
                'price' => $p['price'],
                'priceCurrency' => 'EGP',
                'availability' => 'https://schema.org/MadeToOrder',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => $this->store().'/#store'],
            ] : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function breadcrumbLd(array $p, array $category, string $url, string $brand): array
    {
        $steps = [[$brand, $this->store().'/'], [$category['ar'], $this->store().'/?cat='.rawurlencode($category['id'])], [$p['ar'], $url]];

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn ($step, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], $steps, array_keys($steps),
        )];
    }

    /** The questions as the home page publishes them (its FAQPage block, written by scripts/build-home.mjs). */
    private function faq(string $dir): array
    {
        $home = (string) @file_get_contents($dir.'/index.html');
        if (! preg_match('/<script type="application\/ld\+json" id="ld-faq">(.*?)<\/script>/s', $home, $m)) {
            return [];
        }

        return array_map(fn ($q) => [$this->line($q['name']), $this->line($q['acceptedAnswer']['text'])], json_decode($m[1], true)['mainEntity'] ?? []);
    }

    private function store(): string
    {
        return rtrim((string) config('florea.store_url'), '/');
    }

    private function absolute(string $path): string
    {
        return preg_match('#^https?://#i', $path) ? $path : $this->store().'/'.ltrim($path, '/');
    }

    private function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']'], '', $text)));
    }

    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    }

    /** Fails loudly when product.html changed shape, instead of publishing 70 pages with the template's own text. */
    private function swap(string $html, string $pattern, string $with, bool $groups = false): string
    {
        $out = preg_replace_callback($pattern, fn ($m) => $groups ? str_replace('$1', $m[1], $with) : $with, $html, 1, $count);
        if ($count !== 1 || $out === null) {
            throw new RuntimeException("product.html: nothing matches {$pattern}");
        }

        return $out;
    }

    /** Writes only real changes (the file date is what crawlers compare), and never leaves a half-written page. */
    private function write(string $file, string $content): bool
    {
        if (is_file($file) && file_get_contents($file) === $content) {
            return false;
        }
        $temp = $file.'.'.getmypid().'.tmp';
        if (file_put_contents($temp, $content) === false || ! rename($temp, $file)) {
            @unlink($temp);
            throw new RuntimeException("Cannot write {$file}");
        }

        return true;
    }

    public static function money(int $n): string
    {
        // same characters as Intl ar-EG currency in common.js, so the price does not move when the script takes over
        return "<bdi>\u{200F}".Fmt::num($n)."\u{A0}ج.م.\u{200F}</bdi>";
    }
}
