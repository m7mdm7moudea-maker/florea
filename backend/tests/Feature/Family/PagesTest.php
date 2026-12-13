<?php

namespace Tests\Feature\Family;

use App\Models\Product;
use App\Models\Setting;
use App\Services\Family\FamilyRefresher;
use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use FamilyFixtures {
        setUp as fixtures;
    }
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        $this->fixtures();
        $this->dir = storage_path('framework/testing/family-'.getmypid());
        foreach (['product.html', 'en/product.html', 'index.html'] as $file) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$file));
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->dir));
    }

    private function build(): array
    {
        return app(StorePages::class)->build($this->dir);
    }

    /** The page's text, or null when there is no such page. */
    private function page(string $path): ?string
    {
        return is_file($f = "{$this->dir}/{$path}index.html") ? file_get_contents($f) : null;
    }

    public function test_a_store_without_the_family_writes_the_same_pages(): void
    {
        $this->build();
        $hash = fn () => collect(File::allFiles($this->dir))->mapWithKeys(fn ($f) => [$f->getRelativePathname() => md5_file($f)])->sortKeys()->all();
        $plain = $hash();
        $this->assertNull($this->page('family/'));
        $this->assertStringNotContainsString('fam-', file_get_contents($this->dir.'/products/bouquet-rose.html'));

        $this->familyOn();
        $this->build();
        $this->assertNotNull($this->page('family/'));
        Setting::current()->update(['family_enabled' => false]);
        $changed = $this->build()['changed'];
        $this->assertSame($plain, $hash());
        $this->assertDirectoryDoesNotExist($this->dir.'/family');
        $this->assertContains('https://florea.rafeeqbooks.com/family/', $changed);
        DB::table('family_snapshots')->update(['data' => '{broken']);
        Setting::current()->update(['family_enabled' => true]);
        $this->app->forgetScopedInstances(); // the next request reads it afresh
        $this->build();
        $this->assertSame($plain, $hash(), 'a broken copy never stops the pages');
    }

    public function test_the_campaign_page(): void
    {
        $this->familyOn();
        $changed = $this->build()['changed'];
        $this->assertContains('https://florea.rafeeqbooks.com/en/family/', $changed);
        $ar = $this->page('family/');
        $this->assertStringContainsString('<h1>هدايا عيد الأم من عائلتنا</h1>', $ar);
        $this->assertStringContainsString('<base href="../">', $ar);
        $this->assertStringContainsString('content="index, follow', $ar);
        $this->assertStringContainsString('<link rel="canonical" href="https://florea.rafeeqbooks.com/family/">', $ar);
        $this->assertMatchesRegularExpression('/assets\/css\/style\.css\?v=(\d+)">\n<link rel="stylesheet" href="assets\/css\/family\.css\?v=\1">/', $ar);
        // own picks first and as this store's own cards, then the sisters' with their shop and link
        $this->assertLessThan(strpos($ar, 'scarf-mauve'), strpos($ar, 'data-ids="bouquet-rose"'));
        $this->assertStringContainsString('من متجرنا الشقيق سُمو · طلب وشحن منفصل', $ar);
        $this->assertStringContainsString('https://sumuhijab.com/p/scarf-mauve?utm_source=family&amp;utm_medium=campaign&amp;utm_campaign=florea', $ar);
        $this->assertStringContainsString('href="./family/bundles/complete-gift/"', $ar);
        $en = $this->page('en/family/');
        $this->assertStringContainsString('<base href="../../">', $en);
        $this->assertStringContainsString('See it at Sumu', $en);
        $this->assertStringContainsString('https://sumuhijab.com/en/p/scarf-mauve?', $en);
        $this->assertStringContainsString('/en/family/', file_get_contents($this->dir.'/products/sitemap.xml'));

        // after the last day the page stays for the bundle, and leaves the search engines
        $this->at(strtotime('2027-03-22T00:00:00+02:00'));
        $this->familyOn();
        $this->build();
        $this->assertStringContainsString('content="noindex, follow"', $this->page('family/'));
        $this->assertStringNotContainsString('عيد الأم', $this->page('family/'));
        $this->assertStringNotContainsString('/family/', file_get_contents($this->dir.'/products/sitemap.xml'));
        // and with nothing left there is no page
        $this->familyOn(['bundles' => ['enabled' => false, 'items' => []]]);
        $this->build();
        $this->assertNull($this->page('family/'));
        $this->assertNull($this->page('en/family/bundles/complete-gift/'));
    }

    public function test_a_bundle_page_shows_its_parts_and_their_sum(): void
    {
        Product::whereKey('bouquet-rose')->update(['price' => 600, 'old_price' => null]);
        $this->familyOn();
        $this->build();
        $html = $this->page('family/bundles/complete-gift/');
        $this->assertStringContainsString('<base href="../../../">', $html);
        $this->assertStringContainsString('<base href="../../../../">', $this->page('en/family/bundles/complete-gift/'));
        $this->assertStringContainsString('content="noindex, follow"', $html);
        $this->assertStringContainsString('data-part="bouquet-rose" data-qty="1"', $html);
        $this->assertLessThan(strpos($html, 'book-12'), strpos($html, 'data-part='), "this store's own part is first");
        $this->assertStringContainsString('كمّل في رفيق', $html);
        $this->assertStringContainsString('مجموع تقريبي للمنتجات', $html);
        $this->assertStringContainsString(StorePages::money(600 + 180 + 2 * 250), $html);
        $this->assertStringContainsString('كل متجر بطلب ودفع وشحن منفصل.', $html);
        $this->assertStringContainsString('خصم 50 جنيه على طلب من 500 جنيه في فلوريا', $html);

        // today's price here, without a word from the hub
        Product::whereKey('bouquet-rose')->update(['price' => 620]);
        $this->build();
        $this->assertStringContainsString(StorePages::money(620 + 180 + 2 * 250), $this->page('family/bundles/complete-gift/'));
    }

    public function test_a_bundle_with_a_missing_part_has_no_sum_and_no_old_price(): void
    {
        $base = self::snapshot()['bundles'];
        $with = function (callable $change) use ($base) {
            $b = $base;
            $change($b['items'][0]['parts'][0]);
            $this->familyOn(['bundles' => $b]);
            $this->build();

            return $this->page('family/bundles/complete-gift/');
        };
        foreach ([
            function (&$p) { $p['product_refreshed_at'] = now()->subHours(25)->toIso8601String(); },
            function (&$p) { $p['product']['available'] = false; },
        ] as $change) {
            $html = $with($change);
            $this->assertStringContainsString('مش متاح دلوقتي', $html);
            $this->assertStringNotContainsString(StorePages::money(180), $html);
            $this->assertStringNotContainsString('مجموع تقريبي', $html);
        }
        $html = $with(function (&$p) { $p['product']['price'] = null; });
        $this->assertStringContainsString('السعر عند الطلب', $html);
        $this->assertStringNotContainsString('مجموع تقريبي', $html);
        $this->assertStringContainsString('كمّل في رفيق', $html);

        Product::whereKey('bouquet-rose')->update(['visible' => false]);
        $html = $with(fn () => null);
        $this->assertStringNotContainsString('data-part=', $html);
        $this->assertStringNotContainsString('مجموع تقريبي', $html);
    }

    public function test_texts_from_the_hub_are_escaped(): void
    {
        $b = self::snapshot()['bundles'];
        $b['items'][0]['title'] = ['ar' => '<script>alert(1)</script>', 'en' => '"><img src=x onerror=alert(1)>'];
        $b['items'][0]['parts'][0]['product']['title'] = ['ar' => '<b>x</b>', 'en' => '<b>x</b>'];
        $this->familyOn(['bundles' => $b]);
        $this->build();
        foreach (['', 'en/'] as $l) {
            foreach (['family/', 'family/bundles/complete-gift/'] as $path) {
                $html = $this->page($l.$path);
                $this->assertStringNotContainsString('<script>alert', $html);
                $this->assertStringNotContainsString('<img src=x', $html);
                $this->assertStringNotContainsString('<b>x</b>', $html);
            }
        }
    }

    public function test_a_product_page_keeps_room_for_what_will_come(): void
    {
        $this->familyOn();
        $this->build();
        $slot = fn ($id) => preg_match('/<section class="fam-slot ([ms ]+)"/', file_get_contents("{$this->dir}/products/{$id}.html"), $m) ? $m[1] : null;
        $this->assertSame('m s', $slot('bouquet-rose'));
        $this->assertSame('m', $slot('frame-classic'));
        $s = self::snapshot();
        $this->familyOn(['matches' => ['items' => [$s['matches']['items'][0]]] + $s['matches'], 'bundles' => ['enabled' => false, 'items' => []]]);
        $this->build();
        $this->assertSame('m', $slot('bouquet-rose'));
        $this->assertNull($slot('frame-classic'));
    }

    public function test_the_pages_follow_the_copy_by_themselves_and_call_nobody(): void
    {
        config(['florea.live_pages' => true, 'florea.store_dir' => $this->dir]);
        $this->familyOn();
        Http::fake(['rafeeqbooks.com/*' => Http::response(self::snapshot()), 'api.indexnow.org/*' => Http::response('')]);
        app(FamilyRefresher::class)->run();
        $this->assertNotNull($this->page('family/'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/family/v1/'));
        $file = $this->dir.'/family/index.html';
        touch($file, 1);
        clearstatcache();
        app(FamilyRefresher::class)->run();
        clearstatcache();
        $this->assertSame(1, filemtime($file), 'nothing changed, nothing is written');
        // the campaign's last day passes: the next visit takes it off, with the same copy
        $this->at(self::NOW + 3600 * 23);
        Setting::current()->update(['family_enabled' => false]);
        app(FamilyRefresher::class)->run();
        $this->assertNull($this->page('family/'));
    }
}
