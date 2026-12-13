<?php

namespace Tests\Feature\Family;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Family\FamilyShape;
use App\Services\Family\FamilyShops;
use App\Services\Family\FamilySnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeedAndSnapshotTest extends TestCase
{
    use FamilyFixtures, RefreshDatabase;

    private const HUB = 'https://rafeeqbooks.com/family/v1/snapshot.json';

    // ---------- the feed ----------

    public function test_the_feed_has_exactly_the_agreed_shape(): void
    {
        $res = $this->getJson('/family/v1/products.json?ids=bouquet-rose')->assertOk();
        $this->assertStringContainsString('max-age=300', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $res->headers->get('Cache-Control'));
        $p = Product::find('bouquet-rose');
        $this->assertSame(['shop', 'generated_at', 'products'], array_keys($res->json()));
        $this->assertSame('florea', $res->json('shop'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+0[23]:00$/', $res->json('generated_at'));
        $this->assertSame([[
            'id' => 'bouquet-rose', 'title' => ['ar' => $p->name_ar, 'en' => $p->name_en],
            'url' => ['ar' => 'https://florea.rafeeqbooks.com/products/bouquet-rose.html', 'en' => 'https://florea.rafeeqbooks.com/en/products/bouquet-rose.html'],
            'image' => 'https://florea.rafeeqbooks.com/assets/img/products/bouquet-rose-400.webp',
            'price' => $p->price, 'old_price' => $p->old_price, 'currency' => 'EGP', 'available' => true,
            'category' => ['id' => 'bouquets', 'title' => ['ar' => $p->category->name_ar, 'en' => $p->category->name_en]],
        ]], $res->json('products'));
        // what it says is what the sister shops accept
        $this->assertNotNull(FamilyShape::product($res->json('products.0'), 'florea'));
    }

    public function test_the_feed_never_shows_hidden_products_and_obeys_its_filters(): void
    {
        Product::whereKey('bouquet-rose')->update(['visible' => false]);
        Category::whereKey('shawls')->update(['visible' => false]);
        $this->getJson('/family/v1/products.json?ids=bouquet-rose')->assertOk()->assertJsonPath('products', []);
        $all = $this->getJson('/family/v1/products.json?limit=500')->json('products');
        $this->assertCount(50, $all);
        $this->assertCount(3, $this->getJson('/family/v1/products.json?limit=3')->json('products'));
        $this->assertNotContains('shawls', array_column(array_column($this->getJson('/family/v1/products.json?q=shawl')->json('products'), 'category'), 'id'));
        $found = $this->getJson('/family/v1/products.json?q='.urlencode('ميدالية'))->json('products');
        $this->assertNotEmpty($found);
        $this->getJson('/family/v1/products.json?q[]=x&ids[]=y&limit=abc')->assertOk();
        $this->getJson('/family/v1/products.json?q=%25')->assertOk()->assertJsonPath('products', []);
    }

    // ---------- the copy ----------

    public function test_family_sync_pulls_with_the_key_and_keeps_a_copy(): void
    {
        Http::fake([self::HUB => Http::response(self::snapshot())]);
        Setting::current()->update(['family_enabled' => true]);
        $this->assertSame(0, Artisan::call('family:sync'));
        Http::assertSent(fn ($r) => $r->url() === self::HUB && $r->hasHeader('Authorization', 'Bearer florea-api-key'));
        $this->assertSame(12, app(FamilySnapshot::class)->current()['version']);
    }

    public function test_a_hub_that_is_not_set_up_yet_is_accepted(): void
    {
        $empty = ['version' => 0, 'published_at' => null, 'shops' => [], 'strip' => ['enabled' => false, 'shops_shown_on' => [], 'title' => null],
            'matches' => ['enabled' => false, 'items' => []],
            'campaign' => ['enabled' => false, 'slug' => null, 'title' => null, 'blurb' => null, 'starts_at' => null, 'ends_at' => null, 'picks' => []],
            'bundles' => ['enabled' => false, 'items' => []], 'offers' => ['enabled' => false, 'items' => []]];
        Setting::current()->update(['family_enabled' => true]);
        $this->assertTrue(app(FamilySnapshot::class)->store($empty));
        $this->getJson('/api/family')->assertOk()->assertExactJson(['on' => false]);
    }

    public function test_a_failing_hub_or_a_wrong_answer_keeps_the_last_good_copy(): void
    {
        $this->familyOn();
        $bad = [
            fn () => throw new ConnectionException('timeout'),
            Http::response('', 500),
            Http::response('<html>', 200),
            Http::response(['version' => '12'], 200),
            Http::response(array_diff_key(self::snapshot(), ['offers' => 1]), 200),
            Http::response('', 302, ['Location' => 'https://evil.example/x']),
        ];
        foreach ($bad as $answer) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::preventStrayRequests();
            Http::fake([self::HUB => $answer]);
            $this->assertFalse(app(FamilySnapshot::class)->sync());
            $this->assertNotEmpty(app(FamilySnapshot::class)->row()['error']);
            $this->getJson('/api/family')->assertOk()->assertJsonPath('on', true);
        }
    }

    public function test_a_visit_pulls_after_the_response_once_every_ten_minutes(): void
    {
        $this->familyOn();
        Http::fake([self::HUB => Http::response(self::snapshot(['version' => 13]))]);
        $this->getJson('/api/catalog')->assertOk();
        Http::assertNothingSent();

        $this->at(self::NOW + 601);
        $this->getJson('/api/family')->assertOk();
        $this->getJson('/api/family')->assertOk();
        Http::assertSentCount(1);
        $this->assertSame(13, app(FamilySnapshot::class)->current()['version']);
    }

    public function test_a_hub_that_is_down_is_not_asked_by_every_visitor_and_two_pulls_never_overlap(): void
    {
        $this->familyOn();
        Http::fake([self::HUB => Http::response('', 503)]);
        $this->at(self::NOW + 700);
        $this->getJson('/api/family')->assertOk();
        $this->getJson('/api/family')->assertOk();
        Http::assertSentCount(1);

        $this->at(self::NOW + 900);
        $lock = Cache::lock('family:sync', 30);
        $this->assertTrue($lock->get());
        $this->getJson('/api/family')->assertOk();
        Http::assertSentCount(1);
        $lock->release();
    }

    // ---------- what the store shows ----------

    public function test_the_store_gets_only_what_is_its_own_to_show(): void
    {
        $this->familyOn();
        $this->getJson('/api/catalog')->assertJsonPath('settings.family', true);
        $v = $this->getJson('/api/family', ['Origin' => config('florea.store_origins')[0]])->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', config('florea.store_origins')[0])->json();
        $this->assertSame(['rafeeq', 'sumu'], array_column($v['shops'], 'id'));
        $this->assertSame('عائلة متاجرنا', $v['strip']['title']['ar']);
        $this->assertSame('book-12', $v['matches']['category']['bouquets']['product']['id']);
        $this->assertSame('scarf-rose', $v['matches']['any']['product']['id']);
        $this->assertSame(['bouquet-rose'], $v['campaign']['own']);
        $this->assertSame(['sumu', 'rafeeq'], array_column($v['campaign']['picks'], 'shop'));
        $parts = $v['bundles'][0]['parts'];
        $this->assertSame(['florea', 'rafeeq', 'sumu'], array_column($parts, 'shop'));
        $this->assertSame(Product::find('bouquet-rose')->price, $parts[0]['product']['price'], "this store's own part has today's price, not the copy's");
        $this->assertSame('هديتك من عائلتنا', $v['bundles'][0]['offer']['title']['ar']);
        $this->assertTrue($v['redeem']);
        // nothing an offer's inside should leak: its limits, its past revisions, the version
        $this->assertStringNotContainsString('source_min_spend', json_encode($v));
        $this->assertStringNotContainsString('past_revisions', json_encode($v));
    }

    public function test_every_part_disappears_with_its_own_switch(): void
    {
        foreach (['strip' => 'strip', 'campaign' => 'campaign'] as $part => $key) {
            $this->familyOn([$part => ['enabled' => false] + self::snapshot()[$part]]);
            $this->getJson('/api/family')->assertJsonPath('on', true)->assertJsonPath($key, null);
        }
        $this->familyOn(['matches' => ['enabled' => false] + self::snapshot()['matches']]);
        $this->getJson('/api/family')->assertJsonPath('matches', ['product' => [], 'category' => [], 'any' => null]);
        $this->familyOn(['bundles' => ['enabled' => false] + self::snapshot()['bundles']]);
        $this->getJson('/api/family')->assertJsonPath('bundles', []);
        $this->familyOn(['offers' => ['enabled' => false] + self::snapshot()['offers']]);
        $this->getJson('/api/family')->assertJsonPath('redeem', false)->assertJsonPath('bundles.0.offer', null);
        $this->familyOn(['strip' => ['shops_shown_on' => ['rafeeq']] + self::snapshot()['strip']]);
        $this->getJson('/api/family')->assertJsonPath('strip', null);
    }

    public function test_nothing_shows_without_the_stores_switch_a_key_or_a_fresh_copy(): void
    {
        $off = function (string $why) {
            $this->getJson('/api/family')->assertOk()->assertExactJson(['on' => false]);
            $this->assertArrayNotHasKey('family', $this->getJson('/api/catalog')->json('settings'), $why);
        };
        $off('nothing set up');
        $this->familyOn();
        Setting::current()->update(['family_enabled' => false]);
        $off('the store switched it off');
        Setting::current()->update(['family_enabled' => true]);
        foreach (['family.key', 'family.hub_url'] as $k) {
            $was = config($k);
            config([$k => '']);
            $off($k);
            config([$k => $was]);
        }
        config(['family.sign_key' => '']);
        $this->getJson('/api/family')->assertJsonPath('on', true)->assertJsonPath('redeem', false);

        Http::fake([self::HUB => Http::response('', 500)]);
        $this->at(self::NOW + 24 * 3600 + 1);
        $off('the copy is more than a day old');
    }

    public function test_dates_are_applied_here_and_both_ends_count(): void
    {
        $ends = strtotime('2027-03-21T23:59:59+02:00');
        $show = function (int $at) {
            $this->at($at);
            $this->familyOn();

            return $this->getJson('/api/family')->json('campaign');
        };
        $this->assertNull($show(strtotime('2027-02-28T23:59:59+02:00')));
        $this->assertNotNull($show(strtotime('2027-03-01T00:00:00+02:00')));
        $this->assertNotNull($show($ends));
        $this->assertNull($show($ends + 1));
        // the same copy, after the end: no new answer from the hub is needed
        $this->familyOn(['bundles' => ['enabled' => true, 'items' => [['ends_at' => '2027-03-01T00:00:00+02:00'] + self::snapshot()['bundles']['items'][0]]]]);
        $this->getJson('/api/family')->assertJsonPath('bundles', []);
    }

    public function test_a_siblings_product_that_is_old_or_sold_out_is_not_offered(): void
    {
        $old = now()->subHours(25)->toIso8601String();
        $s = self::snapshot();
        $s['matches']['items'][0]['product_refreshed_at'] = $old;
        $s['matches']['items'][1]['product']['available'] = false;
        $s['campaign']['picks'][0]['product']['available'] = false;
        $s['bundles']['items'][0]['parts'][0]['product_refreshed_at'] = $old;
        $this->familyOn($s);
        $v = $this->getJson('/api/family')->json();
        $this->assertSame(['product' => [], 'category' => [], 'any' => null], $v['matches']);
        $this->assertSame(['rafeeq'], array_column($v['campaign']['picks'], 'shop'));
        $this->assertFalse($v['bundles'][0]['parts'][1]['ok']);
        $this->assertNull($v['bundles'][0]['parts'][1]['product']['price']);
    }

    public function test_links_must_belong_to_their_own_shop(): void
    {
        $ok = self::product('rafeeq', 'book-1', 100);
        $this->assertNotNull(FamilyShape::product($ok, 'rafeeq'));
        $this->assertNull(FamilyShape::product($ok, 'sumu'));
        foreach (['http://rafeeqbooks.com/x', 'https://rafeeqbooks.com.evil.example/x', 'https://rafeeqbooks.com@evil.example/', 'javascript:alert(1)', 'https://rafeeqbooks.com/"onload', '//rafeeqbooks.com/x'] as $url) {
            $this->assertNull(FamilyShape::product(['url' => ['ar' => $url]] + $ok, 'rafeeq'), $url);
            $this->assertNull(FamilyShape::product(['image' => $url] + $ok, 'rafeeq'), $url);
        }
        $this->assertTrue(FamilyShops::owns('florea', 'https://florea-admin.rafeeqbooks.com/storage/a.webp'));
    }

    public function test_local_addresses_are_ignored_in_production(): void
    {
        config(['family.dev_urls' => ['rafeeq' => 'http://127.0.0.1:8101', 'sumu' => 'http://10.0.0.5:80'], 'family.hub_url' => 'http://127.0.0.1:8101']);
        $this->assertSame('http://127.0.0.1:8101', FamilyShops::url('rafeeq'));
        $this->assertSame('https://sumuhijab.com', FamilyShops::url('sumu'), 'only https or 127.0.0.1 may stand in');
        $this->assertSame('http://127.0.0.1:8101', FamilyShops::hub());
        $this->app['env'] = 'production';
        $this->assertSame('https://rafeeqbooks.com', FamilyShops::url('rafeeq'));
        $this->assertNull(FamilyShops::hub());
        $this->assertFalse(FamilyShops::owns('rafeeq', 'http://127.0.0.1:8101/x'));
        $this->app['env'] = 'testing';
    }
}
