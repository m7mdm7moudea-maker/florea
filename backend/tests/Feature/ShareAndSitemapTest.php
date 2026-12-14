<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ShareAndSitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    public function test_share_page_for_seed_product_uses_repo_og_jpeg(): void
    {
        $store = config('florea.store_url');
        $this->get('/p/bouquet-tulip')->assertOk()
            ->assertSee('<meta property="og:image" content="'.$store.'/assets/img/og/bouquet-tulip.jpg">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta property="og:image:type" content="image/jpeg">', false)
            ->assertSee('<link rel="canonical" href="'.$store.'/products/bouquet-tulip.html">', false)
            ->assertSee('<meta property="og:url" content="'.$store.'/products/bouquet-tulip.html">', false);
    }

    public function test_share_page_for_new_product_uses_first_upload(): void
    {
        $cat = Category::first();
        Product::factory()->create([
            'id' => 'rose-box', 'category_id' => $cat->id,
            'images' => ['https://admin.floreahandmade.com/storage/products/x-800.webp'],
        ]);

        $this->get('/p/rose-box')->assertOk()
            ->assertSee('<meta property="og:image" content="https://admin.floreahandmade.com/storage/products/x-800.webp">', false)
            ->assertSee('<meta property="og:image:type" content="image/webp">', false)
            ->assertDontSee('og:image:width');
    }

    public function test_share_page_404_for_hidden_or_missing(): void
    {
        Product::find('bouquet-rose')->update(['visible' => false]);
        Product::find('frame-classic')->delete();
        Category::find('shawls')->update(['visible' => false]);

        $this->get('/p/bouquet-rose')->assertNotFound();
        $this->get('/p/frame-classic')->assertNotFound();
        $this->get('/p/shawl-ivory')->assertNotFound();
        $this->get('/p/no-such-thing')->assertNotFound();
    }

    public function test_share_page_escapes_names(): void
    {
        Product::find('bouquet-tulip')->update(['name_ar' => '<b>"x"</b>', 'desc_ar' => '<script>alert(1)</script>']);

        $html = $this->get('/p/bouquet-tulip')->assertOk()->getContent();

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('&lt;b&gt;&quot;x&quot;&lt;/b&gt;', $html);
        // the redirect script still holds only the validated id
        $this->assertStringContainsString('location.replace(', $html);
    }

    public function test_sitemap_lists_visible_products_only(): void
    {
        Product::find('bouquet-rose')->update(['visible' => false]);
        $store = config('florea.store_url');

        $res = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $res->headers->get('Content-Type'));
        $res->assertSee('<loc>'.$store.'/</loc>', false)
            ->assertSee('<loc>'.$store.'/products/bouquet-tulip.html</loc>', false)
            ->assertSee('<lastmod>', false)
            ->assertDontSee('/products/bouquet-rose.html', false);
        $this->assertStringNotContainsString('track.html', $res->getContent());

        // text pages, category and occasion pages and products, each in both languages, each entry naming the set
        $xml = simplexml_load_string($res->getContent());
        $visible = Product::where('visible', true)->count();
        $listings = count(app(\App\Services\StoreCollections::class)->all(app(\App\Services\CatalogExporter::class)->toArray()));
        $this->assertGreaterThan(15, $listings);
        $guides = 1 + count(app(\App\Services\StoreGuides::class)->index()['order']); // and /guides/ itself
        $this->assertCount(2 * ($visible + $listings + $guides + count(StorePages::PATHS)), $xml->url);
        $res->assertSee('<loc>'.$store.'/collections/bouquets/</loc>', false)
            ->assertSee('<loc>'.$store.'/en/occasions/graduation/</loc>', false);
        $res->assertSee('<loc>'.$store.'/en/products/bouquet-tulip.html</loc>', false)
            ->assertSee('<loc>'.$store.'/how-to-order/</loc>', false)
            ->assertSee('<loc>'.$store.'/en/faq/</loc>', false);
        $this->assertSame(count($xml->url), substr_count($res->getContent(), 'hreflang="x-default"'));
    }

    public function test_backend_robots_blocks_admin_and_api(): void
    {
        $r = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString("User-agent: *\nDisallow: /admin\nDisallow: /api", str_replace("\r\n", "\n", $r));
    }
}
