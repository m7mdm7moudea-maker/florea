<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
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
        File::copy(base_path('../product.html'), $this->dir.'/product.html');
        File::copy(base_path('../index.html'), $this->dir.'/index.html');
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

    private function page(string $id): string
    {
        return File::get("{$this->dir}/products/{$id}.html");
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

        Product::find('lamp-tulip')->update(['visible' => false]);
        $result = $this->build();

        $this->assertSame(1, $result['removed']);
        $this->assertFileDoesNotExist($this->dir.'/products/lamp-tulip.html');
        $this->assertContains(config('florea.store_url').'/products/lamp-tulip.html', $result['changed']);
        $this->assertStringNotContainsString('/lamp-tulip.html', File::get($this->dir.'/products/sitemap.xml'));
        $this->assertStringNotContainsString('/lamp-tulip.html', File::get($this->dir.'/products/llms.txt'));
    }

    public function test_a_changed_template_stops_the_build_instead_of_publishing_empty_pages(): void
    {
        File::put($this->dir.'/product.html', '<html><head></head></html>');
        $this->expectException(RuntimeException::class);
        $this->build();
    }

    public function test_llms_txt_lists_products_prices_and_questions_but_never_the_placeholder_number(): void
    {
        $this->build();
        $txt = File::get($this->dir.'/products/llms.txt');
        $p = Product::find('bouquet-tulip');

        $this->assertStringContainsString("[{$p->name_ar}](".config('florea.store_url')."/products/bouquet-tulip.html): {$p->price} EGP", $txt);
        $this->assertStringContainsString('### الورد بيدبل؟', $txt);
        $this->assertStringNotContainsString('wa.me', $txt);

        Setting::current()->update(['whatsapp' => '201112223334']);
        $this->build();
        $this->assertStringContainsString('https://wa.me/201112223334', File::get($this->dir.'/products/llms.txt'));
    }

    /** product.js replaces the static text when it starts: the two must read the same. */
    public function test_static_text_matches_the_page_script(): void
    {
        $js = File::get(base_path('../assets/js/product.js'));
        $blade = File::get(resource_path('views/store/product.blade.php'));
        preg_match_all('/<(?:p|summary|li)>([^<{]{6,})</u', $blade, $m);
        $this->assertGreaterThan(5, count($m[1]));
        foreach ($m[1] as $text) {
            $this->assertStringContainsString(trim($text), $js);
        }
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
        Http::assertNothingSent();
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
