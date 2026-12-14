<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Services\CatalogExporter;
use App\Services\StoreCollections;
use App\Services\StoreGuides;
use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** /guides/ and /guides/{slug}/: written from data/guides/*.json and the dashboard's catalog (App\Services\StoreGuides). */
class GuidesTest extends TestCase
{
    use RefreshDatabase;

    private const SLUGS = ['handmade-gifts-egypt', 'crochet-works', 'chenille-crochet-or-fresh-flowers', 'gifts-by-budget', 'gifts-for', 'flower-language', 'card-messages'];

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Artisan::call('florea:import-catalog');
        $this->dir = storage_path('framework/testing/guides-'.getmypid());
        File::ensureDirectoryExists($this->dir.'/en');
        foreach (['product.html', 'en/product.html'] as $file) {
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function build(): array
    {
        return app(StorePages::class)->build($this->dir);
    }

    private function guide(string $slug, string $lang = 'ar'): string
    {
        return File::get($this->dir.'/'.($lang === 'en' ? 'en/' : '').'guides/'.($slug === '' ? '' : $slug.'/').'index.html');
    }

    /** @return array<string, array<string, mixed>> the page's JSON-LD blocks by type */
    private function ld(string $html): array
    {
        preg_match_all('/<script type="application\/ld\+json"[^>]*>(.*?)<\/script>/s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->keyBy('@type')->all();
    }

    private function main(string $html): string
    {
        preg_match('/<main.*<\/main>/s', $html, $m);

        return $m[0];
    }

    /** What a person reads: tags out, entities back, one space between words. */
    private function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return array<string, array<string, mixed>> the content files by slug */
    private function files(): array
    {
        return collect(json_decode(File::get(base_path('../data/guides/index.json')), true)['order'])
            ->mapWithKeys(fn ($slug) => [$slug => json_decode(File::get(base_path("../data/guides/{$slug}.json")), true, flags: JSON_THROW_ON_ERROR)])->all();
    }

    public function test_every_guide_is_written_in_both_languages_with_its_own_head(): void
    {
        $result = $this->build();
        $store = config('florea.store_url');
        $this->assertSame(count(self::SLUGS), $result['guides']);
        $heads = [];
        foreach (['', ...self::SLUGS] as $slug) {
            $path = 'guides/'.($slug === '' ? '' : $slug.'/');
            foreach (['ar', 'en'] as $lang) {
                $html = $this->guide($slug, $lang);
                $url = $store.'/'.($lang === 'en' ? 'en/' : '').$path;
                $this->assertSame(1, substr_count($html, '<h1'), $url);
                $this->assertStringContainsString('<html lang="'.$lang.'"', $html);
                $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
                foreach (['ar' => "{$store}/{$path}", 'en' => "{$store}/en/{$path}", 'x-default' => "{$store}/{$path}"] as $code => $href) {
                    $this->assertStringContainsString('<link rel="alternate" hreflang="'.$code.'" href="'.$href.'">', $html);
                }
                $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $html);
                $this->assertStringContainsString('data-path="'.$path.'"', $html);
                $this->assertMatchesRegularExpression('/<meta property="og:image" content="https?:[^"]+\.(webp|jpg)">/', $html);
                $this->assertStringContainsString('assets/js/collection.js', $html);
                $this->assertStringContainsString('assets/css/guides.css', $html);
                $this->assertStringNotContainsString('assets/js/product.js', $html);
                $this->assertDoesNotMatchRegularExpression('/\{[a-z][\w:-]*\}/', $this->main($html), 'a live value was left unfilled');
                preg_match('/<title>(.*?)<\/title>.*?<meta name="description" content="(.*?)">/s', $html, $m);
                $heads[] = $m[1];
                $heads[] = $m[2];
                $this->assertContains($url, $result['changed']);
            }
        }
        $this->assertSame($heads, array_unique($heads));

        // an English page is in English, and its links stay there
        foreach (['', ...self::SLUGS] as $slug) {
            $main = $this->main($this->guide($slug, 'en'));
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $main, $slug);
            $this->assertDoesNotMatchRegularExpression('/href="(?:\.\/|products\/|guides\/)/', $main, $slug);
        }
        $this->assertSame([], $this->build()['changed']); // the same catalog writes the same pages
    }

    public function test_a_guide_that_is_not_in_the_content_has_no_page(): void
    {
        File::ensureDirectoryExists($this->dir.'/guides/old-guide');
        File::put($this->dir.'/guides/old-guide/index.html', 'x');
        $result = $this->build();

        $this->assertDirectoryDoesNotExist($this->dir.'/guides/old-guide');
        $this->assertContains(config('florea.store_url').'/guides/old-guide/', $result['changed']);
        $this->assertEqualsCanonicalizing(self::SLUGS, array_map('basename', glob($this->dir.'/guides/*', GLOB_ONLYDIR)));
        // nothing in .htaccess sends an unknown guide anywhere else: the server answers 404
        $this->assertDoesNotMatchRegularExpression('/RewriteRule [^\n]*guides[^\n]*R=302/', File::get(base_path('../.htaccess')));
    }

    public function test_the_data_says_what_the_page_shows(): void
    {
        $this->build();
        $store = config('florea.store_url');
        foreach (self::SLUGS as $slug) {
            foreach (['ar', 'en'] as $lang) {
                $html = $this->guide($slug, $lang);
                $ld = $this->ld($html);
                $text = $this->text($this->main($html));
                $url = $store.'/'.($lang === 'en' ? 'en/' : '')."guides/{$slug}/";
                preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $html, $h1);

                $this->assertSame($this->text($h1[1]), $ld['Article']['headline']);
                $this->assertSame($lang, $ld['Article']['inLanguage']);
                $this->assertSame($url, $ld['Article']['mainEntityOfPage']);
                $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', $ld['Article']['datePublished']);
                $this->assertGreaterThanOrEqual($ld['Article']['datePublished'], $ld['Article']['dateModified']);
                // author and publisher are the store's own block on the same page (the template names the live store)
                foreach (['author', 'publisher'] as $who) {
                    $this->assertSame('/#store', substr($ld['Article'][$who]['@id'], strlen($store)));
                }
                $this->assertArrayHasKey('OnlineStore', $ld);

                $this->assertCount(3, $ld['BreadcrumbList']['itemListElement']);
                $this->assertSame($url, $ld['BreadcrumbList']['itemListElement'][2]['item']);

                // every question and answer is on the page, word for word, and no other
                $faq = $ld['FAQPage']['mainEntity'];
                $this->assertGreaterThanOrEqual(3, count($faq));
                $this->assertLessThanOrEqual(5, count($faq));
                $this->assertSame(count($faq), substr_count($html, '<div class="faq-a">'));
                foreach ($faq as $q) {
                    $this->assertStringContainsString($q['name'].' '.$q['acceptedAnswer']['text'], $this->text(str_replace('</summary>', ' ', $this->main($html))));
                }

                // the list names the products of the cards, in their order
                preg_match_all('/<article class="card">.*?<h3><a href="[^"]*products\/([a-z0-9-]+)\.html">/s', $html, $cards);
                $shown = array_values(array_unique($cards[1]));
                $this->assertGreaterThanOrEqual(4, count($shown), $slug);
                $this->assertSame(count($shown), $ld['ItemList']['numberOfItems']);
                $this->assertSame(array_map(fn ($id) => $store.'/'.($lang === 'en' ? 'en/' : '')."products/{$id}.html", $shown), array_column($ld['ItemList']['itemListElement'], 'url'));
                $this->assertNotSame('', $text);
            }
        }
    }

    public function test_a_product_taken_off_the_shop_leaves_every_guide_and_an_empty_section_goes(): void
    {
        $this->build();
        $this->assertStringContainsString('/bouquet-hydrangea.html', $this->guide('flower-language'));
        $this->assertStringContainsString('id="f-hydrangea"', $this->guide('flower-language'));
        $this->assertStringContainsString('id="by-count"', $this->guide('gifts-by-budget'));

        Product::whereIn('id', ['bouquet-hydrangea', 'pot-hydrangea'])->update(['visible' => false]);
        Product::where('desc_ar', 'like', '%أقل عدد%')->update(['visible' => false]);
        $this->build();

        foreach (self::SLUGS as $slug) {
            foreach (['ar', 'en'] as $lang) {
                $this->assertStringNotContainsString('-hydrangea.html', $this->guide($slug, $lang), $slug);
            }
        }
        $this->assertStringNotContainsString('f-hydrangea', $this->guide('flower-language')); // the flower, and the links to it
        $this->assertStringNotContainsString('by-count', $this->guide('gifts-by-budget'));
    }

    public function test_a_guide_with_nothing_to_show_is_not_written(): void
    {
        $this->build();
        Product::query()->update(['visible' => false]);
        $result = $this->build();

        $this->assertSame(0, $result['guides']);
        $this->assertFileDoesNotExist($this->dir.'/guides/gifts-by-budget/index.html');
        $this->assertFileDoesNotExist($this->dir.'/en/guides/index.html');
        $this->assertStringNotContainsString('guides/', File::get($this->dir.'/products/sitemap.xml'));
    }

    public function test_the_budget_guide_follows_the_prices_of_the_dashboard(): void
    {
        $this->build();
        $bracket = function (int $max): array {
            preg_match('/<section class="gd-sec" id="under-'.$max.'">(.*?)<\/section>/s', $this->guide('gifts-by-budget'), $m);
            preg_match_all('/<article class="card">.*?products\/([a-z0-9-]+)\.html/s', $m[1] ?? '', $ids);

            return $ids[1];
        };
        foreach ([150 => 0, 300 => 150, 500 => 300] as $max => $min) {
            $ids = $bracket($max);
            $this->assertGreaterThanOrEqual(4, count($ids));
            foreach (Product::find($ids) as $p) {
                $this->assertGreaterThanOrEqual($min, $p->price, $p->id);
                $this->assertLessThan($max, $p->price, $p->id);
                $this->assertStringNotContainsString('أقل عدد', $p->desc_ar); // a price per piece with a minimum quantity is not a gift at that price
            }
        }

        Product::find('rose-bud')->update(['price' => 310]);
        $this->assertContains('rose-bud', $bracket(150));
        $this->build();
        $this->assertNotContains('rose-bud', $bracket(150));

        // no piece left in a bracket: it goes, and the title stops promising it
        Product::where('price', '<', 150)->update(['price' => 200]);
        $this->build();
        $html = $this->guide('gifts-by-budget');
        $this->assertStringNotContainsString('under-150', $html);
        $this->assertStringContainsString('<title>هدايا هاند ميد بأقل من 300 و500 جنيه | فلوريا</title>', $html);
    }

    public function test_terms_and_making_times_come_from_the_dashboard(): void
    {
        $this->build();
        $this->assertStringContainsString('٥٠٪', $this->guide('handmade-gifts-egypt'));
        Setting::current()->update(['deposit_percent' => 40]);
        Product::find('shawl-lilac')->update(['lead_days' => 14]);
        $this->build();

        $html = $this->guide('handmade-gifts-egypt');
        $this->assertStringContainsString('٤٠٪', $html);
        $this->assertStringNotContainsString('٥٠٪', $html);
        $this->assertStringContainsString(trans('store.shipping_text', [], 'ar'), $html);
        $this->assertStringContainsString('لـ ١٤ يوم', $this->guide('crochet-works'));
        // the delivery words are the store's own
        foreach (['ar', 'en'] as $lang) {
            $this->assertStringContainsString(trans('guide.delivery_days', [], $lang), trans('store.time_text', [], $lang));
        }
    }

    public function test_what_needs_a_script_is_written_in_the_page_first(): void
    {
        $this->build();
        $flowers = $this->guide('flower-language');
        foreach (['thanks', 'love', 'sorry', 'congrats', 'miss'] as $id) {
            $this->assertMatchesRegularExpression('/<div class="gd-panel" id="say-'.$id.'">(?:(?!<\/article>).)*<article class="card">/s', $flowers);
            $this->assertStringContainsString('href="guides/flower-language/#say-'.$id.'"', $flowers);
        }
        $cards = $this->guide('card-messages');
        $this->assertGreaterThanOrEqual(54, substr_count($cards, '<li class="gd-msg">'));
        $this->assertSame(substr_count($cards, '<li class="gd-msg">'), substr_count($cards, 'class="gd-copy"'));
        $this->assertDoesNotMatchRegularExpression('/<button(?![^>]* hidden)[^>]*class="gd-copy"/', $this->main($cards)); // no dead button without JavaScript
        $this->assertStringContainsString('assets/js/guide.js?v=', $cards);
        $this->assertStringContainsString('data-copied="'.trans('guide.copied', [], 'ar').'"', $cards); // what the copy button says back
        $this->assertStringNotContainsString('assets/js/guide.js', $this->guide('crochet-works'));
    }

    public function test_the_guides_are_reachable_from_the_shop_the_sitemap_and_llms(): void
    {
        $this->build();
        $store = config('florea.store_url');
        $this->assertStringContainsString('href="guides/" data-i18n="nav_guides"', $this->guide(''));
        $this->assertStringContainsString('href="en/guides/" data-i18n="nav_guides"', File::get($this->dir.'/en/products/bouquet-tulip.html'));
        $sitemap = File::get($this->dir.'/products/sitemap.xml');
        $llms = File::get($this->dir.'/products/llms.txt');
        foreach (['', ...self::SLUGS] as $slug) {
            $path = 'guides/'.($slug === '' ? '' : $slug.'/');
            $this->assertStringContainsString("<loc>{$store}/{$path}</loc>", $sitemap);
            $this->assertStringContainsString("<loc>{$store}/en/{$path}</loc>", $sitemap);
            $this->assertStringContainsString("]({$store}/{$path})", $llms);
            if ($slug !== '') {
                $this->assertStringContainsString('href="./guides/'.$slug.'/"', $this->guide(''));
                $this->assertGreaterThanOrEqual(2, preg_match_all('/<li><a href="\.\/guides\/(?!'.$slug.'\/)[a-z-]+\/"/', $this->guide($slug)), $slug);
            }
        }
        // each category and occasion page names the guides about it
        foreach (glob($this->dir.'/{collections,occasions}/*/index.html', GLOB_BRACE) as $file) {
            $this->assertMatchesRegularExpression('/<li><a href="\.\/guides\/[a-z-]+\/">/', File::get($file), $file);
        }
        // and every link of a guide leads to a page that is written
        foreach (['', ...self::SLUGS] as $slug) {
            foreach (['ar', 'en'] as $lang) {
                preg_match_all('/href="(?:\.\/|en\/)((?:collections|occasions|guides|products)\/[^"#]+)/', $this->main($this->guide($slug, $lang)), $m);
                foreach (array_unique($m[1]) as $path) {
                    $this->assertFileExists($this->dir.'/'.$path.(str_ends_with($path, '/') ? 'index.html' : ''));
                }
            }
        }
    }

    public function test_the_content_is_complete_in_both_languages_and_honest(): void
    {
        $files = $this->files();
        $this->assertSame(self::SLUGS, array_keys($files));
        $index = json_decode(File::get(base_path('../data/guides/index.json')), true);
        $listings = array_column(app(StoreCollections::class)->all(app(CatalogExporter::class)->toArray()), 'path');
        $ids = Product::pluck('id')->all();
        $titles = [];
        foreach ([...$files, 'index' => $index] as $slug => $g) {
            foreach (['ar', 'en'] as $lang) {
                foreach (['name', 'title', 'description', 'h1', 'answer'] as $key) {
                    $this->assertNotEmpty($g[$lang][$key] ?? null, "{$slug}.{$lang}.{$key}");
                }
                $brand = ' | '.config("florea.brand_{$lang}");
                $this->assertStringEndsWith($brand, $g[$lang]['title']);
                $this->assertLessThanOrEqual(60, mb_strlen(str_replace($brand, '', $g[$lang]['title'])), "{$slug}.{$lang}.title");
                $this->assertLessThanOrEqual(155, mb_strlen($g[$lang]['description']), "{$slug}.{$lang}.description");
                $titles[] = $g[$lang]['title'];
            }
            if ($slug === 'index') {
                continue;
            }
            $this->assertCount(count($g['ar']['faq']), $g['en']['faq'], $slug);
            foreach ($g['sections'] as $s) {
                $this->assertTwins($s, "{$slug}#{$s['id']}");
            }
            $this->assertSame([], array_diff($g['pages'], $listings), "{$slug}: pages that are not there");
            $this->assertSame([], array_diff($g['next'], self::SLUGS));
            $named = [];
            array_walk_recursive($g, function ($value, $key) use (&$named) {
                is_int($key) && is_string($value) && preg_match('/^[a-z]+(-[a-z0-9]+)+$/', $value) ? $named[] = $value : null;
            });
            $this->assertSame([], array_values(array_diff($named, $ids, self::SLUGS, array_column(app(CatalogExporter::class)->toArray()['categories'], 'id'))), "{$slug}: products or categories that are not in the catalog");
        }
        $this->assertSame($titles, array_unique($titles));

        $all = collect($files)->push($index)->map(fn ($g) => json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode("\n");
        $this->assertDoesNotMatchRegularExpression('/[0-9٠-٩][0-9٠-٩٬,.]*\s*(?:جنيه|ج\.م|EGP|L\.?E\b)|(?:EGP|L\.?E)\s*[0-9]/u', $all, 'a price is typed in the texts');
        $this->assertDoesNotMatchRegularExpression('/[0-9٠-٩]\s*[%٪]/u', $all, 'a percentage is typed in the texts');
        $this->assertDoesNotMatchRegularExpression('/—|رقم واحد في|أرخص من|الأرخص في|number one|cheapest|most trusted|#1\b|رفيق|سُ?مو\b|rafeeq|sumu|سنين|for years/iu', $all);
    }

    /** Every Arabic text of a section has an English one of the same shape. */
    private function assertTwins(array $node, string $at): void
    {
        if (isset($node['ar']) || isset($node['en'])) {
            $shape = fn ($x) => is_array($x) ? array_map(fn ($v) => is_array($v) && ! array_is_list($v) ? array_keys($v) : (is_array($v) ? count($v) : 1), $x) : 1;
            $ar = $node['ar'] ?? null;
            $en = $node['en'] ?? null;
            $this->assertSame(is_array($ar) ? array_keys($ar) : 1, is_array($en) ? array_keys($en) : 1, "{$at}: ar and en differ");
            $this->assertEquals($shape($ar), $shape($en), "{$at}: ar and en differ in shape");
        }
        foreach ($node as $key => $child) {
            if (is_array($child) && $key !== 'ar' && $key !== 'en') {
                $this->assertTwins($child, "{$at}.{$key}");
            }
        }
    }

    public function test_card_messages_fit_the_card(): void
    {
        $guide = $this->files()['card-messages'];
        $sections = array_values(array_filter($guide['sections'], fn ($s) => isset($s['ar']['messages'])));
        $this->assertCount(9, $sections);
        $seen = [];
        foreach ($sections as $s) {
            foreach (['ar', 'en'] as $lang) {
                $own = $s[$lang]['messages'];
                $this->assertGreaterThanOrEqual(6, count($own));
                $this->assertLessThanOrEqual(8, count($own));
                foreach ($own as $m) {
                    $seen[] = $m['text'];
                    // the card of a product and of «صمّم هديتك» takes 160 characters, the name included
                    $this->assertLessThanOrEqual(145, mb_strlen($m['text']), $m['text']);
                }
                $this->assertNotEmpty(array_filter($own, fn ($m) => str_contains($m['text'], '{name}')), "{$s['id']}.{$lang}: none has a place for the name");
            }
        }
        $this->assertSame($seen, array_unique($seen));
        $this->assertStringContainsString('id="p-card" type="text" maxlength="160"', File::get(base_path('../assets/js/product.js')));
    }

    public function test_the_guides_read_their_own_files_only(): void
    {
        $data = app(CatalogExporter::class)->toArray();
        $guides = app(StoreGuides::class)->all($data, app(StoreCollections::class)->all($data));
        $this->assertSame(self::SLUGS, array_column($guides, 'slug'));

        // a guide added later: a file and its name in the order, nothing else
        $dir = $this->dir.'/content';
        File::copyDirectory(base_path('../data/guides'), $dir);
        $index = json_decode(File::get($dir.'/index.json'), true);
        $index['order'][] = 'new-one';
        File::put($dir.'/index.json', json_encode($index));
        File::copy($dir.'/crochet-works.json', $dir.'/new-one.json');
        config(['florea.guides_dir' => $dir]);
        $this->build();
        $this->assertFileExists($this->dir.'/guides/new-one/index.html');
        $this->assertFileExists($this->dir.'/en/guides/new-one/index.html');
    }
}
