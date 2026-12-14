<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderSource;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\CatalogExporter;
use App\Services\CatalogImporter;
use App\Services\Family\FamilyFeed;
use App\Services\Family\FamilyOffers;
use App\Services\OrderPlacer;
use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A percent off: `price` stays what the owner typed, and every place a customer sees a price says the same reduced one. */
class ProductDiscountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Artisan::call('florea:import-catalog');
        $this->actingAs(User::factory()->create());
    }

    private function row(string $id): array
    {
        return collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', $id);
    }

    private function form(Product $p, array $over = []): array
    {
        return $over + [
            'category_id' => $p->category_id, 'name_ar' => $p->name_ar, 'name_en' => $p->name_en, 'desc_ar' => $p->desc_ar, 'desc_en' => $p->desc_en,
            'price' => $p->price, 'old_price' => $p->old_price, 'lead_days' => $p->lead_days, 'visible' => 1,
        ];
    }

    /** @return array<string, array{int, ?int, ?int, int, ?int}> price, old price, percent, what she pays, what is struck */
    public static function prices(): array
    {
        return [
            'no discount' => [450, null, null, 450, null],
            'only an old price' => [450, 600, null, 450, 600],
            'the discount is rounded up, in her favour' => [455, null, 15, 386, 455],
            'a whole percent' => [450, null, 20, 360, 450],
            'the higher old price is the struck one' => [450, 600, 20, 360, 600],
            'never free' => [1, null, 90, 1, null],
        ];
    }

    #[DataProvider('prices')]
    public function test_one_rule_for_what_she_pays_and_what_is_struck(int $price, ?int $old, ?int $percent, int $pays, ?int $struck): void
    {
        $p = new Product(['price' => $price, 'old_price' => $old, 'discount_percent' => $percent]);
        $this->assertSame([$pays, $struck], [$p->salePrice(), $p->struckPrice()]);
    }

    public function test_ticked_products_get_a_percent_and_the_typed_price_is_untouched(): void
    {
        $was = Product::find('bouquet-tulip')->price;
        $other = $this->row('bouquet-peony');
        $r = $this->postJson('/admin/products/discount', ['ids' => ['bouquet-tulip'], 'percent' => 20])->assertOk();
        $r->assertJson(['message' => 'خصم 20% بقى شغّال على منتج واحد.', 'items' => ['bouquet-tulip' => ['typed' => $was, 'percent' => 20, 'struck' => $was]]]);

        $p = Product::find('bouquet-tulip');
        $this->assertSame([$was, 20], [(int) $p->price, $p->discount_percent]);
        $this->assertSame([$p->salePrice(), $was], [$this->row('bouquet-tulip')['price'], $this->row('bouquet-tulip')['old']]);
        $this->assertSame($other, $this->row('bouquet-peony'));

        $this->postJson('/admin/products/discount', ['ids' => ['bouquet-tulip'], 'percent' => null])->assertOk()->assertJson(['message' => 'اتشال الخصم من منتج واحد.']);
        $this->assertSame([$was, null], [$this->row('bouquet-tulip')['price'], $this->row('bouquet-tulip')['old']]);
    }

    public function test_the_whole_shop_at_once_and_back(): void
    {
        $n = Product::count();
        $before = $this->getJson('/api/catalog')->json('products');
        $this->postJson('/admin/products/discount', ['all' => true, 'percent' => 15])->assertOk()->assertJsonCount($n, 'items');
        $this->assertSame($n, Product::where('discount_percent', 15)->count());

        $this->postJson('/admin/products/discount', ['all' => true, 'percent' => null])->assertOk();
        $this->assertSame(0, Product::whereNotNull('discount_percent')->count());
        $this->assertSame($before, $this->getJson('/api/catalog')->json('products'));
        $this->postJson('/admin/products/discount', ['all' => true, 'percent' => null])->assertStatus(422);
    }

    public function test_bad_percents_and_empty_ticks_change_nothing(): void
    {
        foreach ([0, 91, -5, 'abc', 12.5] as $bad) {
            $this->postJson('/admin/products/discount', ['ids' => ['bouquet-tulip'], 'percent' => $bad])->assertStatus(422)->assertJsonValidationErrors(['percent' => 'من 1 لـ 90']);
        }
        $this->postJson('/admin/products/discount', ['ids' => [], 'percent' => 10])->assertStatus(422)->assertJsonValidationErrors(['ids' => 'حدد منتج']);
        $this->postJson('/admin/products/discount', ['percent' => 10])->assertStatus(422);
        $this->postJson('/admin/products/discount', ['ids' => ['bouquet-tulip']])->assertStatus(422); // no percent at all is not «take it off»
        $this->assertSame(0, Product::whereNotNull('discount_percent')->count());

        auth()->logout();
        $this->postJson('/admin/products/discount', ['all' => true, 'percent' => 10])->assertStatus(401);
    }

    public function test_the_order_the_bag_code_and_the_dashboard_order_charge_the_reduced_price(): void
    {
        $p = Product::find('bouquet-tulip');
        $p->update(['price' => 455, 'discount_percent' => 15]);
        $customer = ['name' => 'منى', 'phone' => '01012345678', 'governorate' => 'القاهرة'];
        $items = [['product_id' => 'bouquet-tulip', 'qty' => 2]];

        $site = app(OrderPlacer::class)->place(['customer' => $customer, 'items' => $items], OrderSource::Site);
        $this->assertSame(386, $site->items()->first()->unit_price);
        $this->post('/admin/orders', ['source' => 'whatsapp', 'customer' => $customer, 'items' => [['kind' => 'product'] + $items[0]]])->assertSessionHasNoErrors();
        $this->assertSame(386, Order::latest('id')->first()->items()->first()->unit_price);
        $this->get('/admin/orders/create')->assertSee('data-base="386"', false);
        $this->mock(FamilyOffers::class)->shouldReceive('quote')->once()->with('code', 772)->andReturn(['amount' => 72, 'title' => [], 'gift' => null]);
        $this->postJson('/api/family/quote', ['token' => 'code', 'items' => $items])->assertOk()->assertJson(['items_total' => 772, 'total' => 700]);
        // an order already placed keeps the price it was placed with
        $p->update(['discount_percent' => null]);
        $this->assertSame(386, $site->items()->first()->unit_price);
    }

    public function test_pages_feed_and_popup_say_the_reduced_price(): void
    {
        Product::find('bouquet-tulip')->update(['price' => 455, 'discount_percent' => 15]);
        $feed = collect(app(FamilyFeed::class)->toArray()['products'])->firstWhere('id', 'bouquet-tulip') ?? app(FamilyFeed::class)->toArray('', ['bouquet-tulip'])['products'][0];
        $this->assertSame([386, 455], [$feed['price'], $feed['old_price']]);

        $this->get('/admin/popup')->assertSee('386 ج بدل 455');
        $popup = ['on' => 1, 'style' => 'list', 'title_ar' => 'عروض', 'items' => ['bouquet-tulip']];
        $this->putJson('/admin/popup', $popup)->assertOk();
        Product::find('bouquet-tulip')->update(['discount_percent' => null]);
        $this->putJson('/admin/popup', $popup)->assertJsonValidationErrors('items');
    }

    public function test_the_store_pages_are_rebuilt_once_for_the_whole_request(): void
    {
        $dir = storage_path('framework/testing/discount-'.getmypid());
        foreach (['product.html', 'en/product.html', 'index.html', 'faq/index.html'] as $file) {
            File::ensureDirectoryExists(dirname("$dir/$file"));
            File::copy(base_path('../'.$file), "$dir/$file");
        }
        $builds = 0;
        $this->app->extend(StorePages::class, function ($pages) use (&$builds) {
            $builds++;

            return $pages;
        });
        config(['florea.live_pages' => true, 'florea.store_dir' => $dir]);
        (new AppServiceProvider($this->app))->boot();
        $builds = 0;
        $this->postJson('/admin/products/discount', ['all' => true, 'percent' => 20])->assertOk();
        $this->assertSame(1, $builds);

        $p = Product::find('bouquet-tulip');
        $html = File::get("$dir/products/bouquet-tulip.html");
        preg_match('/id="ld-product">(.*?)<\/script>/s', $html, $m);
        $this->assertSame($p->salePrice(), json_decode($m[1], true)['offers']['price']);
        $this->assertLessThan($p->price, $p->salePrice());
        $this->assertMatchesRegularExpression('/class="price pdp-price">.*<s>/', $html);
        $this->assertSame(app(CatalogExporter::class)->toJson(), File::get("$dir/products/catalog.json"));
        File::deleteDirectory($dir);
    }

    public function test_a_backup_brings_the_typed_prices_and_the_percent_back(): void
    {
        Product::find('bouquet-tulip')->update(['price' => 455, 'old_price' => 600, 'discount_percent' => 15]);
        Product::find('bouquet-peony')->update(['price' => 300, 'discount_percent' => 10]);
        $backup = json_decode(app(CatalogExporter::class)->toJson(), true);
        Product::query()->update(['price' => 1, 'old_price' => null, 'discount_percent' => null]);

        app(CatalogImporter::class)->import($backup);
        $this->assertSame(['price' => 455, 'old_price' => 600, 'discount_percent' => 15], Product::find('bouquet-tulip')->only(['price', 'old_price', 'discount_percent']));
        $this->assertSame(['price' => 300, 'old_price' => null, 'discount_percent' => 10], Product::find('bouquet-peony')->only(['price', 'old_price', 'discount_percent']));
        $this->assertNull(Product::find('set-rose-letter')->discount_percent);
        $this->assertSame($backup['products'], json_decode(app(CatalogExporter::class)->toJson(), true)['products']);
    }

    public function test_saving_a_price_says_what_the_site_shows(): void
    {
        $p = Product::find('bouquet-tulip');
        $url = '/admin/products/bouquet-tulip';
        $this->putJson($url, $this->form($p, ['price' => '٤٥٠', 'discount_on' => '1', 'discount_percent' => '١٥']))
            ->assertOk()->assertExactJson(['message' => 'تم الحفظ. السعر على الموقع دلوقتي 382 ج.م (بعد خصم 15%).']);
        $this->get($url.'/edit')->assertOk()->assertSee('value="15"', false)->assertSee('name="discount_on" value="1" checked', false);

        // a post that does not know about the discount (a tab opened before) leaves it
        $this->putJson($url, $this->form($p, ['price' => 500]))->assertJson(['message' => 'تم الحفظ. السعر على الموقع دلوقتي 425 ج.م (بعد خصم 15%).']);
        $this->putJson($url, $this->form($p, ['price' => 500, 'discount_on' => '1', 'discount_percent' => '']))->assertJsonValidationErrors('discount_percent');
        $this->putJson($url, $this->form($p, ['price' => 500, 'discount_on' => '1', 'discount_percent' => '95']))->assertJsonValidationErrors('discount_percent');

        // «من غير خصم» wins over whatever the percent field still holds
        $this->putJson($url, $this->form($p, ['price' => 500, 'discount_on' => '0', 'discount_percent' => '15']))->assertJson(['message' => 'تم الحفظ. السعر على الموقع دلوقتي 500 ج.م.']);
        $this->assertNull(Product::find('bouquet-tulip')->discount_percent);
        $this->assertSame(500, $this->row('bouquet-tulip')['price']);
    }

    public function test_the_list_shows_both_prices_and_filters_by_discount(): void
    {
        Product::find('bouquet-tulip')->update(['price' => 450, 'discount_percent' => 15]);
        $this->get('/admin/products?discount=on')->assertOk()->assertSee('data-id="bouquet-tulip"', false)->assertDontSee('data-id="bouquet-peony"', false)
            ->assertSee('السعر الأساسي 450 ج.م')->assertSee('خصم 15%')->assertSee('خصم على الكل');
        $this->get('/admin/products?discount=off')->assertDontSee('data-id="bouquet-tulip"', false)->assertSee('data-id="bouquet-peony"', false);
        $this->get('/admin/products?discount=on&cat=medals')->assertOk()->assertDontSee('data-id="bouquet-tulip"', false);
    }
}
