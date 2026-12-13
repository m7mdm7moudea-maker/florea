<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\CatalogExporter;
use App\Services\StorePages;
use App\Support\IndexNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class StorePagesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Artisan::call('florea:import-catalog');
        $this->dir = storage_path('framework/testing/store-'.getmypid());
        File::ensureDirectoryExists($this->dir.'/assets/img/og');
        File::ensureDirectoryExists($this->dir.'/en');
        File::ensureDirectoryExists($this->dir.'/faq');
        foreach (['product.html', 'en/product.html', 'index.html', 'faq/index.html'] as $file) {
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
        File::put($this->dir.'/assets/img/og/bouquet-tulip.jpg', 'x');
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

    private function page(string $id, string $folder = ''): string
    {
        return File::get("{$this->dir}/{$folder}products/{$id}.html");
    }

    /** @return array<string, array<string, mixed>> the page's JSON-LD blocks by type */
    private function ld(string $html): array
    {
        preg_match_all('/<script type="application\/ld\+json"[^>]*>(.*?)<\/script>/s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->keyBy('@type')->all();
    }

    public function test_a_product_page_says_everything_without_javascript(): void
    {
        $this->assertSame(Product::count(), $this->build()['pages']);

        $p = Product::find('bouquet-tulip');
        $url = config('florea.store_url').'/products/bouquet-tulip.html';
        $html = $this->page('bouquet-tulip');

        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString("<h1>{$p->name_ar}</h1>", $html);
        $this->assertStringContainsString("<title>{$p->name_ar} | فلوريا</title>", $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.config('florea.store_url').'/assets/img/og/bouquet-tulip.jpg">', $html);
        $this->assertStringContainsString($p->desc_ar, $html);
        $this->assertStringContainsString('<base href="../">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('href="products/bouquet-tulip.html#main"', $html);
        $this->assertStringContainsString('data-product="bouquet-tulip"', $html);
        $this->assertSame(4, substr_count($html, '<article class="card">'));

        preg_match('/id="ld-product">(.*?)<\/script>/s', $html, $m);
        $ld = json_decode($m[1], true);
        $this->assertSame($p->price, $ld['offers']['price']);
        $this->assertSame('EGP', $ld['offers']['priceCurrency']);
        $this->assertSame($url, $ld['url']);
    }

    public function test_every_product_has_an_english_twin_and_each_names_the_other(): void
    {
        $this->build();
        $p = Product::find('bouquet-tulip');
        $store = config('florea.store_url');
        $ar = $this->page($p->id);
        $en = $this->page($p->id, 'en/');

        $this->assertCount(Product::count(), File::glob($this->dir.'/en/products/*.html'));
        foreach ([$ar, $en] as $html) {
            $this->assertStringContainsString('<link rel="alternate" hreflang="ar" href="'.$store.'/products/bouquet-tulip.html">', $html);
            $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="'.$store.'/en/products/bouquet-tulip.html">', $html);
            $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="'.$store.'/products/bouquet-tulip.html">', $html);
            $this->assertStringContainsString('data-path="products/bouquet-tulip.html"', $html);
        }
        $this->assertStringContainsString('id="lang-btn" href="en/products/bouquet-tulip.html"', $ar);

        $this->assertStringContainsString('<html lang="en" dir="ltr"', $en);
        $this->assertStringContainsString("<h1>{$p->name_en}</h1>", $en);
        $this->assertStringContainsString("<title>{$p->name_en} | Floréa</title>", $en);
        $this->assertStringContainsString('<link rel="canonical" href="'.$store.'/en/products/bouquet-tulip.html">', $en);
        $this->assertSame(1, substr_count($en, '<base '));
        $this->assertStringContainsString('<base href="../../">', $en);
        $this->assertStringContainsString('id="lang-btn" href="./products/bouquet-tulip.html"', $en);
        $this->assertStringContainsString('href="en/products/bouquet-tulip.html#main"', $en);
        $this->assertStringContainsString('<bdi>EGP'."\u{A0}".number_format($p->price).'</bdi>', $en);
        $this->assertStringNotContainsString('noindex', $en);
        preg_match('/<main.*<\/main>/s', $en, $main);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $main[0]);
        $this->assertDoesNotMatchRegularExpression('/href="(?:\.\/|products\/)/', $main[0]);
    }

    public function test_structured_data_has_no_dangling_reference(): void
    {
        $this->build();
        foreach (['', 'en/'] as $folder) {
            $ld = $this->ld($this->page('bouquet-tulip', $folder));
            $this->assertEqualsCanonicalizing(['OnlineStore', 'Product', 'BreadcrumbList'], array_keys($ld));
            $this->assertStringEndsWith('/#store', $ld['OnlineStore']['@id']);
            // the template names the live store; both use the same address there
            $this->assertSame('/#store', substr($ld['Product']['offers']['seller']['@id'], strlen(config('florea.store_url'))));
            // no shipping or return figures until the store publishes them
            $this->assertArrayNotHasKey('shippingDetails', $ld['Product']['offers']);
            $this->assertArrayNotHasKey('hasMerchantReturnPolicy', $ld['Product']['offers']);
        }
    }

    public function test_photos_and_price_read_well_without_the_page_around_them(): void
    {
        Product::find('bouquet-tulip')->update(['price' => 1640, 'desc_ar' => 'توليب وردي.']);
        $this->build();
        $html = $this->page('bouquet-tulip');

        $this->assertStringContainsString('alt="'.Product::find('bouquet-tulip')->name_ar.': توليب وردي"', $html);
        $this->assertStringContainsString('<bdi>1,640 ج.م. <small aria-hidden="true">(١٬٦٤٠)</small></bdi>', $html);
        $this->assertSame(1640, $this->ld($html)['Product']['offers']['price']);

        $long = ['ar' => 'ورد', 'dAr' => str_repeat('وردة كبيرة ', 10).'. '.str_repeat('كلام ', 20)];
        $this->assertStringNotContainsString('كلام', StorePages::alt($long, 'ar'));
        $this->assertSame('ورد · ٢', StorePages::alt($long, 'ar', 1));
    }

    public function test_text_is_escaped(): void
    {
        Product::find('bouquet-tulip')->update(['name_ar' => '<b>"x"</b> $1', 'desc_ar' => '</script><script>alert(1)</script>']);
        $this->build();
        $html = $this->page('bouquet-tulip');

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('<h1>&lt;b&gt;&quot;x&quot;&lt;/b&gt; $1</h1>', $html);
        $this->assertStringNotContainsString('<script>alert', File::get($this->dir.'/index.html'));
    }

    public function test_an_uploaded_photo_is_the_share_image_without_wrong_dimensions(): void
    {
        $photo = 'https://florea-admin.rafeeqbooks.com/storage/products/x-800.webp';
        Product::factory()->create(['id' => 'rose-box', 'category_id' => Category::first()->id, 'images' => [$photo]]);
        $this->build();

        $this->assertStringContainsString('<meta property="og:image" content="'.$photo.'">', $this->page('rose-box'));
        $this->assertStringNotContainsString('og:image:width', $this->page('rose-box'));
    }

    public function test_hidden_products_lose_their_page_and_unchanged_files_are_left_alone(): void
    {
        $this->build();
        $this->assertSame([], $this->build()['changed']);

        Product::find('frame-classic')->update(['visible' => false]);
        $result = $this->build();

        $this->assertSame(1, $result['removed']);
        $this->assertFileDoesNotExist($this->dir.'/products/frame-classic.html');
        $this->assertContains(config('florea.store_url').'/products/frame-classic.html', $result['changed']);
        $this->assertStringNotContainsString('/frame-classic.html', File::get($this->dir.'/products/sitemap.xml'));
        $this->assertFileDoesNotExist($this->dir.'/en/products/frame-classic.html');
        $this->assertContains(config('florea.store_url').'/en/products/frame-classic.html', $result['changed']);
        $this->assertStringNotContainsString('/frame-classic.html', File::get($this->dir.'/products/llms.txt').File::get($this->dir.'/products/llms-full.txt'));
    }

    public function test_a_changed_template_stops_the_build_instead_of_publishing_empty_pages(): void
    {
        File::put($this->dir.'/product.html', '<html><head></head></html>');
        $this->expectException(RuntimeException::class);
        $this->build();
    }

    public function test_llms_txt_is_an_index_and_llms_full_txt_is_the_catalog(): void
    {
        Setting::current()->update(['whatsapp' => '201000000000']);
        $this->build();
        $store = config('florea.store_url');
        $index = File::get($this->dir.'/products/llms.txt');
        $full = File::get($this->dir.'/products/llms-full.txt');
        $p = Product::find('bouquet-tulip');

        foreach (StorePages::PATHS as $path => $name) {
            $this->assertStringContainsString("[{$name}]({$store}/{$path})", $index);
            $this->assertStringContainsString("{$store}/en/{$path}", $index);
        }
        $this->assertStringContainsString("{$store}/llms-full.txt", $index);
        $this->assertStringContainsString("{$store}/?cat={$p->category_id}", $index);
        $this->assertLessThan(strlen($full) / 3, strlen($index));

        $this->assertStringContainsString("[{$p->name_ar}]({$store}/products/bouquet-tulip.html): {$p->price} EGP", $full);
        $this->assertSame(Product::count(), substr_count($full, "]({$store}/products/"));
        $this->assertStringContainsString('### الورد بيدبل؟', $full);
        foreach ([$index, $full] as $txt) {
            $this->assertStringContainsString('فلوريا للورد والهدايا هاند ميد / Floréa Handmade Flowers & Gifts', $txt);
            $this->assertStringNotContainsString('wa.me', $txt); // the placeholder number is never published
            $this->assertStringContainsString('من 2 لـ 10 أيام بعد العربون', $txt);
        }

        Setting::current()->update(['whatsapp' => '201112223334']);
        $this->build();
        $this->assertStringContainsString('https://wa.me/201112223334', File::get($this->dir.'/products/llms.txt'));
    }

    /** product.js replaces the static text when it starts: the two must read the same. */
    public function test_static_text_matches_the_page_script(): void
    {
        $js = File::get(base_path('../assets/js/product.js')).File::get(base_path('../assets/js/common.js'));
        foreach (['ar', 'en'] as $lang) {
            foreach (trans('store', [], $lang) as $key => $text) {
                foreach (preg_split('/:(?:percent|days)/', $text) as $part) {
                    $this->assertStringContainsString($part, $js, "lang/{$lang}/store.php: {$key}");
                }
            }
        }
        $this->assertSame(array_keys(trans('store', [], 'ar')), array_keys(trans('store', [], 'en')));
    }

    public function test_a_dashboard_change_rebuilds_the_pages_on_the_live_store_only(): void
    {
        $edit = fn () => $this->actingAs(User::factory()->create())->post('/admin/products/bouquet-tulip/toggle', ['field' => 'best']);
        $edit();
        $this->assertFileDoesNotExist($this->dir.'/products/sitemap.xml');

        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        (new AppServiceProvider($this->app))->boot();
        $edit()->assertSessionHasNoErrors();
        $this->assertFileExists($this->dir.'/products/sitemap.xml');
        $this->assertFileExists($this->dir.'/products/bouquet-tulip.html');
        $this->assertFileExists($this->dir.'/en/products/bouquet-tulip.html');
        Http::assertNothingSent();
    }

    public function test_the_chosen_look_is_written_for_the_first_paint(): void
    {
        $file = $this->dir.'/products/theme.js';
        $this->build();
        $this->assertSame('window.flLive={"mood":"romantic","season":"none","scheme":"auto","hero":"calm"};'."\n", File::get($file));

        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        (new AppServiceProvider($this->app))->boot();
        $this->actingAs(User::factory()->create())->put('/admin/theme', ['mood' => 'romantic', 'season' => 'none', 'scheme' => 'auto', 'hero' => 'bloom'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('"hero":"bloom"', File::get($file));
    }

    public function test_the_store_fallback_copy_of_the_catalog_follows_the_dashboard(): void
    {
        $file = $this->dir.'/products/catalog.json';
        $this->build();
        $this->assertSame(app(CatalogExporter::class)->toJson(), File::get($file));

        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        (new AppServiceProvider($this->app))->boot();
        $best = fn () => collect(json_decode(File::get($file), true)['products'])->firstWhere('id', 'bouquet-tulip')['best'];
        $before = $best();
        $this->actingAs(User::factory()->create())->post('/admin/products/bouquet-tulip/toggle', ['field' => 'best'])->assertSessionHasNoErrors();
        $this->assertSame(! $before, $best());
        $this->assertSame(app(CatalogExporter::class)->toJson(), File::get($file));
    }

    public function test_indexnow_gets_changed_pages_in_production_only(): void
    {
        IndexNow::submit(['https://x.test/a']);
        Http::assertNothingSent();

        $this->app['env'] = 'production';
        $this->artisan('florea:build-pages', ['--dir' => $this->dir])->assertSuccessful();
        Http::assertSent(fn ($r) => $r['key'] === File::get($this->dir.'/products/indexnow.txt') && in_array(config('florea.store_url').'/products/bouquet-tulip.html', $r['urlList'], true));
    }
}
