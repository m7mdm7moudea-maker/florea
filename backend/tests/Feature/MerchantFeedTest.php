<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CatalogExporter;
use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** «قياس الزيارات والمبيعات»: the products file, and the Meta and Google numbers the store reads. */
class MerchantFeedTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Artisan::call('florea:import-catalog');
        Product::query()->whereNotIn('id', ['bouquet-tulip', 'bouquet-rose', 'acc-bookmark'])->get()->each->forceDelete();
        $this->dir = storage_path('framework/testing/feed-'.getmypid());
        File::ensureDirectoryExists($this->dir.'/en');
        File::ensureDirectoryExists($this->dir.'/faq');
        File::ensureDirectoryExists($this->dir.'/assets/img/products');
        foreach (['product.html', 'en/product.html', 'faq/index.html', 'assets/img/products/bouquet-tulip-800.webp'] as $file) {
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @return array<string, array<string, string>> */
    private function feed(): array
    {
        app(StorePages::class)->build($this->dir);
        $xml = simplexml_load_string(File::get($this->dir.'/products/feed.xml'));
        $this->assertNotFalse($xml);
        $items = [];
        foreach ($xml->channel->item as $item) {
            $fields = [];
            foreach ($item->children('g', true) as $name => $value) {
                $fields[$name] ??= (string) $value;
            }
            $items[$fields['id']] = $fields;
        }

        return $items;
    }

    public function test_each_item_is_what_its_page_says(): void
    {
        Product::findOrFail('bouquet-rose')->update(['price' => 600, 'old_price' => null, 'discount_percent' => 10]);
        $items = $this->feed();
        $this->assertEqualsCanonicalizing(['bouquet-tulip', 'bouquet-rose', 'acc-bookmark'], array_keys($items));

        foreach ($items as $id => $item) {
            $html = File::get($this->dir."/products/{$id}.html");
            preg_match('/<script type="application\/ld\+json" id="ld-product">(.*?)<\/script>/s', $html, $m);
            $ld = json_decode($m[1], true);
            $this->assertSame($ld['productID'], $item['id']);
            $this->assertSame($ld['url'], $item['link']);
            $this->assertSame($ld['offers']['price'].' EGP', $item['sale_price'] ?? $item['price']);
            $this->assertSame(['in stock', 'new', 'فلوريا', 'no'], [$item['availability'], $item['condition'], $item['brand'], $item['identifier_exists']]);
        }
        $this->assertSame(['600 EGP', '540 EGP'], [$items['bouquet-rose']['price'], $items['bouquet-rose']['sale_price']]);
        $this->assertArrayNotHasKey('sale_price', $items['bouquet-tulip']);
    }

    public function test_the_photos_are_jpeg_and_an_old_one_is_taken_away(): void
    {
        $file = fn (array $item) => $this->dir.str_replace(rtrim(config('florea.store_url'), '/'), '', $item['image_link']);
        $items = $this->feed();
        $jpeg = $file($items['bouquet-tulip']);
        $this->assertSame(IMAGETYPE_JPEG, getimagesize($jpeg)[2]);
        // a photo that is not at hand keeps its own address
        $this->assertStringEndsWith('.webp', $items['bouquet-rose']['image_link']);

        Product::findOrFail('bouquet-tulip')->update(['visible' => false]);
        $this->assertArrayNotHasKey('bouquet-tulip', $this->feed());
        $this->assertFileDoesNotExist($jpeg);
    }

    public function test_no_price_or_no_photo_is_left_out(): void
    {
        Product::findOrFail('bouquet-rose')->update(['price' => 0]);
        Product::findOrFail('acc-bookmark')->update(['images' => []]);
        $this->assertSame(['bouquet-tulip'], array_keys($this->feed()));
    }

    public function test_empty_fields_reach_nobody(): void
    {
        $this->assertArrayNotHasKey('tracking', $this->getJson('/api/catalog')->assertOk()->json('settings'));
        app(StorePages::class)->build($this->dir);
        $this->assertStringNotContainsString('tracking', File::get($this->dir.'/products/catalog.json'));
    }

    public function test_the_numbers_are_saved_and_given_to_the_store_but_not_to_the_backup(): void
    {
        $s = Setting::current();
        $form = ['whatsapp' => $s->whatsapp, 'deposit_percent' => 50, 'governorates' => 'القاهرة'];
        $this->actingAs(User::factory()->create());
        $this->get('/admin/settings')->assertOk()->assertSee('قياس الزيارات والمبيعات')->assertSee('/feeds/products.xml');

        $this->put('/admin/settings', $form + ['pixel_id' => '<script>', 'ga4_id' => 'UA-1'])->assertSessionHasErrors(['pixel_id', 'ga4_id']);
        $this->assertNull(Setting::current()->pixel_id);

        $this->put('/admin/settings', $form + ['pixel_id' => ' 100000000000003 ', 'ga4_id' => 'g-test000003'])->assertSessionHasNoErrors();
        $ids = ['pixel' => '100000000000003', 'ga4' => 'G-TEST000003'];
        $this->assertSame($ids, $this->getJson('/api/catalog')->json('settings.tracking'));
        $this->assertStringNotContainsString('tracking', app(CatalogExporter::class)->toJson());

        $this->put('/admin/settings', $form + ['pixel_id' => '', 'ga4_id' => 'G-TEST000003'])->assertSessionHasNoErrors();
        $this->assertSame(['ga4' => 'G-TEST000003'], $this->getJson('/api/catalog')->json('settings.tracking'));
    }
}
