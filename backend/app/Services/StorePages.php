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
 * - `en/products/{id}.html`: the same page in English, from en/product.html
 * - `products/sitemap.xml`, `llms.txt` (an index), `llms-full.txt` (the whole catalog) and the IndexNow key, served from the root by .htaccess
 * - `products/catalog.json`: the same JSON as /api/catalog, read by the store when the API does not answer
 *
 * Both folders are generated, so they are not in git. They are rebuilt on every deploy (`florea:build-pages`) and after
 * every catalog change in the dashboard (AppServiceProvider). A missing page falls back to product.html?id= (.htaccess).
 * The other pages (home, /faq/, /about/, /how-to-order/) and both templates are written by scripts/build-pages.mjs.
 */
class StorePages
{
    public const FOLDER = 'products';

    /** Pages with an address of their own besides the products, the same in both languages (PATHS in scripts/build-pages.mjs). */
    public const PATHS = ['' => 'الرئيسية', 'faq/' => 'أسئلة شائعة', 'about/' => 'عن فلوريا', 'how-to-order/' => 'إزاي تطلب'];

    /** Set in the old demo catalog: not a real number, so it is never published as a contact. */
    private const PLACEHOLDER_WHATSAPP = '201000000000';

    public function __construct(private CatalogExporter $catalog) {}

    /**
     * @param  string  $dir  folder that holds product.html
     * @return array{pages: int, removed: int, changed: list<string>} pages and removed count products; changed = public URLs that are new or different
     */
    public function build(string $dir): array
    {
        $data = $this->catalog->toArray();
        $keep = array_map(fn ($p) => $p['id'].'.html', $data['products']);
        $removed = 0;
        $changed = [];
        // English first: an Arabic page sends visitors who chose English to its twin, so the twin must exist by then
        foreach (['en', 'ar'] as $lang) {
            $file = $dir.'/'.$this->prefix($lang).'product.html';
            $template = @file_get_contents($file);
            if ($template === false) {
                throw new RuntimeException("{$file} not found");
            }
            $out = $dir.'/'.$this->prefix($lang).self::FOLDER;
            if (! is_dir($out) && ! mkdir($out, 0755) && ! is_dir($out)) {
                throw new RuntimeException("Cannot create {$out}");
            }
            foreach ($data['products'] as $product) {
                if ($this->write($out.'/'.$product['id'].'.html', $this->page($template, $product, $data, $dir, $lang))) {
                    $changed[] = $this->url($product['id'], $lang);
                }
            }
            foreach (glob($out.'/*.html') ?: [] as $old) {
                if (! in_array(basename($old), $keep, true)) {
                    unlink($old);
                    $removed += $lang === 'ar' ? 1 : 0;
                    $changed[] = $this->url(basename($old, '.html'), $lang);
                }
            }
        }

        $out = $dir.'/'.self::FOLDER;
        $this->write($out.'/sitemap.xml', $this->sitemap($dir));
        $this->write($out.'/llms.txt', $this->llms($data));
        $this->write($out.'/llms-full.txt', $this->llmsFull($data, $dir));
        $this->write($out.'/indexnow.txt', IndexNow::key());
        // the store's fallback when the API is down (assets/js/data.js): the live catalog, so it is never older than the
        // last dashboard change. data/catalog.json in the repo stays the last resort (refreshed by «حدّث النسخة الاحتياطية»)
        $this->write($out.'/catalog.json', $this->catalog->encode($data));
        // read in the <head> of the home page, so the first visit already opens with the chosen look
        $this->write($out.'/theme.js', 'window.flLive='.json_encode($data['settings']['theme']).";\n");

        return ['pages' => count($keep), 'removed' => $removed, 'changed' => $changed];
    }

    public function url(string $id, string $lang = 'ar'): string
    {
        return $this->store().'/'.$this->prefix($lang).self::FOLDER.'/'.rawurlencode($id).'.html';
    }

    private function prefix(string $lang): string
    {
        return $lang === 'en' ? 'en/' : '';
    }

    /** @param  string|null  $dir  folder that holds the store's pages: the file date of a text page is its lastmod */
    public function sitemap(?string $dir = null): string
    {
        $dir ??= (string) config('florea.store_dir');
        $ids = array_column($this->catalog->toArray()['products'], 'images', 'id');
        $dates = Product::query()->whereIn('id', array_keys($ids))->get(['id', 'updated_at'])->keyBy('id');
        $e = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        // both languages are listed, and each entry names the whole set
        $entry = function (string $ar, string $en, ?string $date, string $image = '') use ($e): string {
            $links = '';
            foreach (['ar' => $ar, 'en' => $en, 'x-default' => $ar] as $code => $href) {
                $links .= '<xhtml:link rel="alternate" hreflang="'.$code.'" href="'.$e($href).'"/>';
            }
            $rest = ($date ? "<lastmod>{$date}</lastmod>" : '').$links
                .($image ? '<image:image><image:loc>'.$e($image).'</image:loc></image:image>' : '')."</url>\n";

            return '  <url><loc>'.$e($ar).'</loc>'.$rest.'  <url><loc>'.$e($en).'</loc>'.$rest;
        };

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
        foreach (array_keys(self::PATHS) as $path) {
            $time = @filemtime($dir.'/'.$path.'index.html');
            $xml .= $entry($this->store().'/'.$path, $this->store().'/en/'.$path, $time ? date('Y-m-d', $time) : null);
        }
        foreach ($ids as $id => $images) {
            $date = $dates[$id]->updated_at ?? null;
            $xml .= $entry($this->url($id), $this->url($id, 'en'), $date?->toDateString(), $this->absolute($images[0]));
        }

        return $xml.'</urlset>'."\n";
    }

    /**
     * What an AI assistant needs to answer about the store, and where to find the rest.
     *
     * @param  array<string, mixed>  $data  catalog
     */
    public function llms(array $data): string
    {
        $out = [...$this->about($data), '', '## الصفحات', ''];
        foreach (self::PATHS as $path => $name) {
            $out[] = "- [{$name}]({$this->store()}/{$path})، وبالإنجليزي: {$this->store()}/en/{$path}";
        }
        $out[] = '- [تتبّع طلبك]('.$this->store().'/track.html): بكود الطلب ورقم الموبايل.';
        $out[] = '- [الكتالوج كامل]('.$this->store().'/llms-full.txt): كل منتج بسعره ووصفه ورابطه، والأسئلة الشائعة بإجاباتها.';
        $out[] = '- كل منتج ليه صفحة إنجليزي بنفس الاسم تحت '.$this->store().'/en/'.self::FOLDER.'/';

        array_push($out, '', '## الأقسام', '');
        foreach ($data['categories'] as $category) {
            $prices = array_column(array_filter($data['products'], fn ($p) => $p['cat'] === $category['id']), 'price');
            if ($prices === []) {
                continue;
            }
            $range = min($prices) === max($prices) ? min($prices) : 'من '.min($prices).' لـ '.max($prices);
            $out[] = "- [{$this->line($category['ar'])}]({$this->store()}/?cat=".rawurlencode($category['id'])
                ."): {$this->line($category['en'])}. عدد المنتجات ".count($prices)."، والسعر {$range} EGP.";
        }

        $best = array_values(array_filter($data['products'], fn ($p) => $p['best']));
        if ($best !== []) {
            array_push($out, '', '## الأكثر طلباً', '', ...array_map($this->productLine(...), $best));
        }

        return implode("\n", $out)."\n";
    }

    /** @param array<string, mixed> $data catalog @param string $dir folder that holds faq/index.html */
    public function llmsFull(array $data, string $dir): string
    {
        $out = [...$this->about($data), '- الملف المختصر: '.$this->store().'/llms.txt'];
        foreach ($data['categories'] as $category) {
            $own = array_values(array_filter($data['products'], fn ($p) => $p['cat'] === $category['id']));
            if ($own !== []) {
                array_push($out, '', "## {$this->line($category['ar'])} ({$this->line($category['en'])})", '', ...array_map($this->productLine(...), $own));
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
     * The head of both files. The city stays out until the store gives it (docs/HOSTING.md).
     *
     * @param  array<string, mixed>  $data  catalog
     * @return list<string>
     */
    private function about(array $data): array
    {
        $s = $data['settings'];
        $phone = preg_replace('/\D/', '', $s['whatsapp']);
        $host = parse_url($this->store(), PHP_URL_HOST);
        $lead = array_column($data['products'], 'leadDays');
        $out = [
            '# فلوريا (Floréa)', '',
            '> متجر مصري لورد الشنيل والهدايا الهاند ميد: بوكيهات، إكسسوارات، ميداليات تكريم، براويز، كروشيه وعلب هدايا. كل قطعة بتتعمل بالإيد حسب الطلب، بالألوان وكلام الكارت اللي يختاره العميل.', '',
            '- الاسم الكامل: فلوريا للورد والهدايا هاند ميد / Floréa Handmade Flowers & Gifts.',
            "- مين فلوريا دي: متجر أونلاين في مصر لورد الشنيل والكروشيه الهاند ميد، موقعه الرسمي {$host}. مش محل ورد طبيعي، ومش أي نشاط تاني اسمه فلوريا.",
            '- الموقع: '.$this->store().'/ وبالإنجليزي '.$this->store().'/en/',
            '- الاسم بيتكتب كمان: Floréa، Florea، Florea Handmade، فلوريا هاند ميد، فلوريا ورد، فلوريه، فلورية، فلورييا، فلورا هاند ميد، Floria Handmade.',
            '- الدولة: مصر. الأسعار بالجنيه المصري (EGP).',
            '- الطلب: من صفحة المنتج أو من «صمّم هديتك» في الرئيسية، والتأكيد على واتساب.',
            "- الدفع: عربون {$s['depositPercent']}% لتأكيد الطلب والباقي عند الاستلام.",
            '- الشحن: '.trans('store.shipping_text', [], 'ar'),
            '- مدة التنفيذ: '.($lead ? 'من '.min($lead).' لـ '.max($lead).' أيام بعد العربون حسب القطعة (مكتوبة في صفحة كل منتج)، وبعدها التوصيل من 3 لـ 10 أيام حسب المحافظة.' : 'بتختلف حسب القطعة، وبتتأكد وقت الطلب.'),
        ];
        if ($phone !== '' && $phone !== self::PLACEHOLDER_WHATSAPP) {
            $out[] = '- واتساب وتليفون: +'.$phone.' (https://wa.me/'.$phone.')';
        }
        if ($s['instagram'] !== '') {
            $out[] = '- انستجرام: https://instagram.com/'.ltrim($s['instagram'], '@');
        }
        $out[] = '- متجر شقيق للكتب: رفيق، https://rafeeqbooks.com/';

        return $out;
    }

    /** A product's making time in words, as time() in assets/js/product.js writes it. */
    public static function days(int $n, string $lang): string
    {
        return match (true) {
            $lang === 'en' => $n === 1 ? '1 day' : "{$n} days",
            $n === 1 => 'يوم',
            $n === 2 => 'يومين',
            default => Fmt::num($n).($n <= 10 ? ' أيام' : ' يوم'),
        };
    }

    private function productLine(array $p): string
    {
        return "- [{$this->line($p['ar'])}]({$this->url($p['id'])}): {$p['price']} EGP"
            .($p['old'] ? " (بدل {$p['old']})" : '').'. '.$this->line($p['dAr']);
    }

    /**
     * @param  array<string, mixed>  $p  product as the catalog exports it
     * @param  array<string, mixed>  $data  catalog
     */
    private function page(string $html, array $p, array $data, string $dir, string $lang): string
    {
        $categories = array_column($data['categories'], null, 'id');
        $brand = (string) config("florea.brand_{$lang}");
        $title = "{$p[$lang]} | {$brand}";
        $description = self::description($p, $lang);
        $url = $this->url($p['id'], $lang);
        $path = self::FOLDER.'/'.$p['id'].'.html';
        $og = is_file("{$dir}/assets/img/og/{$p['id']}.jpg");
        $image = $og ? $this->store().'/assets/img/og/'.rawurlencode($p['id']).'.jpg' : $this->absolute($p['images'][0]);

        $meta = [
            'name="robots"' => 'index, follow, max-image-preview:large',
            'name="description"' => $description,
            'property="og:title"' => $title,
            'property="og:description"' => $description,
            'property="og:url"' => $url,
            'property="og:image"' => $image,
            'name="twitter:title"' => $title,
            'name="twitter:description"' => $description,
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
        $alternates = '';
        foreach (['ar' => 'ar', 'en' => 'en', 'x-default' => 'ar'] as $code => $twin) {
            $alternates .= "\n".'<link rel="alternate" hreflang="'.$code.'" href="'.e($this->url($p['id'], $twin)).'">';
        }
        $html = $this->swap($html, '/<link rel="canonical" href="[^"]*">/', '<link rel="canonical" href="'.e($url).'">'.$alternates);
        // the store's files sit above this folder, so every relative link keeps working from there (the English template has a <base> of its own)
        $html = $this->swap($html, '/<meta charset="utf-8">(?:\s*<base [^>]*>)?/', "<meta charset=\"utf-8\">\n<base href=\"".($lang === 'en' ? '../../' : '../').'">');
        // the head script and the language link use it to find the same page in the other language
        $html = $this->swap($html, '/ data-path="[^"]*"/', ' data-path="'.e($path).'"');
        $html = $this->swap($html, '/(<a class="lang-btn" id="lang-btn" href=")[^"]*"/', '$1'.($lang === 'en' ? './' : 'en/').$path.'"', true);
        // with a <base>, "#main" alone would point at the home page
        $html = $this->swap($html, '/(<a class="skip" href=")[^"]*"/', '$1'.$this->prefix($lang).$path.'#main"', true);
        $html = $this->swap($html, '/<\/head>/', '<link rel="preload" as="image" href="'.e($first).'" fetchpriority="high">'."\n"
            .'<script type="application/ld+json" id="ld-product">'.$this->json($this->productLd($p, $url, $brand, $lang))."</script>\n"
            .'<script type="application/ld+json">'.$this->json($this->breadcrumbLd($p, $categories[$p['cat']], $url, $brand, $lang))."</script>\n</head>");
        $html = $this->swap($html, '/<body class="pdp-page">/', '<body class="pdp-page" data-product="'.e($p['id']).'">');

        $view = ['p' => $p, 'lang' => $lang, 't' => trans('store', [], $lang), 'home' => $lang === 'en' ? 'en/' : './', 'categories' => $categories, 'deposit' => (int) $data['settings']['depositPercent'], 'related' => $this->related($p, $data['products'])];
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
    private function productLd(array $p, string $url, string $brand, string $lang): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $p[$lang],
            'alternateName' => $p[$lang === 'ar' ? 'en' : 'ar'],
            'description' => self::description($p, $lang),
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
                'seller' => ['@id' => $this->store().'/#store'], // the OnlineStore block both templates carry (ld-store)
            ] : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function breadcrumbLd(array $p, array $category, string $url, string $brand, string $lang): array
    {
        $home = $this->store().'/'.$this->prefix($lang);
        $steps = [[$brand, $home], [$category[$lang], $home.'?cat='.rawurlencode($category['id'])], [$p[$lang], $url]];

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn ($step, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1]], $steps, array_keys($steps),
        )];
    }

    /** The questions as /faq/ publishes them (its FAQPage block, written by scripts/build-pages.mjs). */
    private function faq(string $dir): array
    {
        $page = (string) @file_get_contents($dir.'/faq/index.html');
        if (! preg_match('/<script type="application\/ld\+json" id="ld-faq">(.*?)<\/script>/s', $page, $m)) {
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

    public static function description(array $p, string $lang): string
    {
        return $p[$lang === 'en' ? 'dEn' : 'dAr'];
    }

    /** What a product photo shows, from the product's own words. Same rule as altOf() in assets/js/common.js. */
    public static function alt(array $p, string $lang, int $i = 0): string
    {
        if ($i > 0) {
            return $p[$lang].' · '.($lang === 'ar' ? Fmt::num($i + 1) : $i + 1);
        }
        $text = trim(self::description($p, $lang));
        if (mb_strlen($text) > 140) {
            $text = preg_split('/[.\n]/u', $text)[0];
        }

        return $p[$lang].': '.preg_replace('/\.$/u', '', $text);
    }

    /** Same characters as Intl currency in common.js, so the price does not move when the script takes over. */
    public static function money(int $n, string $lang = 'ar'): string
    {
        return $lang === 'en' ? "<bdi>EGP\u{A0}".number_format($n).'</bdi>' : "<bdi>\u{200F}".Fmt::num($n)."\u{A0}ج.م.\u{200F}</bdi>";
    }

    /** The product page's price: Latin digits, then the Arabic ones. Same as priceBoth() in common.js. */
    public static function price(int $n, string $lang): string
    {
        return $lang === 'en' ? self::money($n, $lang) : '<bdi>'.number_format($n).' ج.م. <small aria-hidden="true">('.Fmt::num($n).')</small></bdi>';
    }
}
