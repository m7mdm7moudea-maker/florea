<?php

namespace Tests\Feature\Family;

use App\Models\Setting;
use App\Services\Family\FamilySnapshot;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

/** The contract's own example (docs/FAMILY.md), everything switched on, at a fixed moment. No test here may reach the network. */
trait FamilyFixtures
{
    protected const SIGN_KEY = 'test-sign-key-0123456789abcdef0123456789abcdef';

    protected const NOW = 1804000000; // between the shared vector's iat and exp: 2027-03-02, Cairo

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['family.hub_url' => 'https://rafeeqbooks.com', 'family.key' => 'florea-api-key', 'family.sign_key' => self::SIGN_KEY, 'florea.store_url' => 'https://floreahandmade.com']);
        Artisan::call('florea:import-catalog');
        $this->at(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    protected function at(int $timestamp): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp($timestamp, 'Africa/Cairo'));
        CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestamp($timestamp, 'Africa/Cairo'));
    }

    protected static function product(string $shop, string $id, int|float $price, array $over = []): array
    {
        $base = ['rafeeq' => 'https://rafeeqbooks.com', 'sumu' => 'https://sumuhijab.com', 'florea' => 'https://floreahandmade.com'][$shop];

        return array_replace([
            'id' => $id, 'title' => ['ar' => "منتج {$id}", 'en' => "Product {$id}"],
            'url' => ['ar' => "{$base}/p/{$id}", 'en' => "{$base}/en/p/{$id}"], 'image' => "{$base}/img/{$id}.webp",
            'price' => $price, 'old_price' => null, 'currency' => 'EGP', 'available' => true,
            'category' => ['id' => 'books-novels', 'title' => ['ar' => 'روايات', 'en' => 'Novels']],
        ], $over);
    }

    protected static function offer(array $over = []): array
    {
        return array_replace([
            'id' => 5, 'revision' => 2, 'enabled' => true,
            'past_revisions' => [['revision' => 1, 'benefit' => ['type' => 'fixed', 'value' => 40, 'max_discount' => null, 'gift_label' => null], 'redeem_min_spend' => 500]],
            'issuer_shops' => ['rafeeq', 'sumu'], 'redeem_shop' => 'florea', 'issue_on' => 'delivered', 'source_min_spend' => 300,
            'benefit' => ['type' => 'fixed', 'value' => 50, 'max_discount' => null, 'gift_label' => null], 'redeem_min_spend' => 500,
            'starts_at' => null, 'ends_at' => '2027-12-31T23:59:59+02:00', 'token_ttl_days' => 14,
            'title' => ['ar' => 'هديتك من عائلتنا', 'en' => 'A gift from our family'],
            'terms' => ['ar' => 'خصم 50 جنيه على طلب من 500 جنيه في فلوريا. طلب وشحن منفصل.', 'en' => 'EGP 50 off an order of EGP 500 at Floréa.'],
        ], $over);
    }

    protected static function snapshot(array $over = []): array
    {
        $fresh = CarbonImmutable::now()->subHour()->toIso8601String();
        $shop = fn ($id, $ar, $en, $url) => ['id' => $id, 'name' => ['ar' => $ar, 'en' => $en], 'tagline' => ['ar' => "سطر {$ar}", 'en' => "{$en} line"], 'url' => $url, 'logo' => "{$url}/logo.png"];

        return array_replace([
            'version' => 12, 'published_at' => $fresh,
            'shops' => [$shop('rafeeq', 'رفيق', 'Rafeeq', 'https://rafeeqbooks.com'), $shop('sumu', 'سُمو', 'Sumu', 'https://sumuhijab.com'), $shop('florea', 'فلوريا', 'Floréa', 'https://floreahandmade.com')],
            'home' => ['enabled' => true, 'shops_shown_on' => ['rafeeq', 'sumu', 'florea']],
            'strip' => ['enabled' => true, 'shops_shown_on' => ['rafeeq', 'sumu', 'florea'], 'title' => ['ar' => 'عائلة متاجرنا', 'en' => 'Our family of shops']],
            'matches' => ['enabled' => true, 'items' => [
                ['id' => 7, 'on_shop' => 'florea', 'on_type' => 'category', 'on_ref' => 'bouquets', 'label' => ['ar' => 'يكمّل اختيارك', 'en' => 'Goes well with it'], 'note' => ['ar' => 'كتاب مع البوكيه', 'en' => 'A book with it'],
                    'product' => ['shop' => 'rafeeq'] + self::product('rafeeq', 'book-12', 180), 'product_refreshed_at' => $fresh],
                ['id' => 8, 'on_shop' => 'florea', 'on_type' => 'any', 'on_ref' => null, 'label' => ['ar' => 'يكمّل اختيارك', 'en' => 'Goes well with it'], 'note' => null,
                    'product' => ['shop' => 'sumu'] + self::product('sumu', 'scarf-rose', 250), 'product_refreshed_at' => $fresh],
                ['id' => 9, 'on_shop' => 'rafeeq', 'on_type' => 'any', 'on_ref' => null, 'label' => ['ar' => 'يكمّل اختيارك', 'en' => 'Goes well with it'], 'note' => null,
                    'product' => ['shop' => 'florea'] + self::product('florea', 'bouquet-rose', 650), 'product_refreshed_at' => $fresh],
            ]],
            'campaign' => ['enabled' => true, 'slug' => 'mothers-day', 'title' => ['ar' => 'هدايا عيد الأم من عائلتنا', 'en' => "Mother's Day gifts from our family"], 'blurb' => ['ar' => 'هدايا تكمّل بعض', 'en' => 'Gifts that go together'],
                'starts_at' => '2027-03-01T00:00:00+02:00', 'ends_at' => '2027-03-21T23:59:59+02:00',
                'picks' => [['shop' => 'sumu', 'product' => self::product('sumu', 'scarf-mauve', 270)], ['shop' => 'florea', 'product' => self::product('florea', 'bouquet-rose', 650)], ['shop' => 'rafeeq', 'product' => self::product('rafeeq', 'book-7', 150)]]],
            'bundles' => ['enabled' => true, 'items' => [
                ['id' => 2, 'slug' => 'complete-gift', 'revision' => 1, 'enabled' => true, 'title' => ['ar' => 'هدية كاملة', 'en' => 'The complete gift'], 'blurb' => ['ar' => 'كتاب وبوكيه وخمار', 'en' => 'A book, a bouquet and a scarf'], 'starts_at' => null, 'ends_at' => null,
                    'parts' => [
                        ['shop' => 'rafeeq', 'qty' => 1, 'product' => self::product('rafeeq', 'book-12', 180), 'product_refreshed_at' => $fresh],
                        ['shop' => 'florea', 'qty' => 1, 'product' => self::product('florea', 'bouquet-rose', 1), 'product_refreshed_at' => $fresh],
                        ['shop' => 'sumu', 'qty' => 2, 'product' => self::product('sumu', 'scarf-rose', 250), 'product_refreshed_at' => $fresh],
                    ], 'offer_id' => 5],
            ]],
            'offers' => ['enabled' => true, 'items' => [self::offer(), self::offer(['id' => 6, 'issuer_shops' => ['florea'], 'redeem_shop' => 'rafeeq', 'past_revisions' => []])]],
        ], $over);
    }

    /** The store as it is once the owner has switched the family on and a copy has arrived. */
    protected function familyOn(array $snapshot = []): void
    {
        Setting::current()->update(['family_enabled' => true]);
        $this->assertTrue(app(FamilySnapshot::class)->store(self::snapshot($snapshot)), 'the fixture must match the contract');
    }
}
