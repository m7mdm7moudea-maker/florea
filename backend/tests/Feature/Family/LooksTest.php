<?php

namespace Tests\Feature\Family;

use App\Models\Product;
use App\Models\User;
use App\Services\Family\FamilyLooks;
use App\Services\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** «تسوّق المشهد», with a tiny look of its own: a bouquet from here, a scarf from Sumu and a book from Rafeeq. */
class LooksTest extends TestCase
{
    use FamilyFixtures {
        setUp as fixtures;
    }
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        $this->fixtures();
        $this->dir = storage_path('framework/testing/looks-'.getmypid());
        foreach (['product.html', 'en/product.html', 'index.html'] as $file) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$file));
            File::copy(base_path('../'.$file), $this->dir.'/'.$file);
        }
        config(['florea.store_dir' => $this->dir]);
        $this->files('corner', ['bouquet' => 'florea', 'scarf' => 'sumu', 'book' => 'rafeeq']);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->dir));
    }

    private function files(string $slug, array $layers): void
    {
        File::ensureDirectoryExists($dir = "{$this->dir}/family-looks/{$slug}");
        File::put($dir.'/look.json', json_encode(['slug' => $slug, 'width' => 1120, 'height' => 1400, 'title' => ['ar' => 'x', 'en' => 'x'], 'alt' => ['ar' => 'ركن هادي', 'en' => 'A quiet corner'],
            'layers' => array_map(fn ($key, $shop) => ['key' => $key, 'shop' => $shop, 'product' => 'from-the-files', 'box' => [0.1, 0.1, 0.2, 0.2], 'spot' => [0.2, 0.2], 'hit' => [[0.1, 0.1], [0.3, 0.1], [0.2, 0.3]], 'z' => 1, 'label' => ['ar' => "قطعة {$key}", 'en' => $key]], array_keys($layers), $layers)]));
        foreach (['base', ...array_keys($layers)] as $name) {
            foreach (FamilyLooks::SIZES as $size) {
                File::put("{$dir}/{$name}-{$size}.webp", 'x');
            }
        }
    }

    private static function look(array $over = [], array $layers = []): array
    {
        $fresh = now()->subHour()->toIso8601String();
        $layer = fn (string $key, array $product) => array_replace(['key' => $key, 'enabled' => true, 'product' => $product, 'product_refreshed_at' => $fresh], $layers[$key] ?? []);

        return ['enabled' => true, 'items' => [array_replace(['slug' => 'corner', 'enabled' => true, 'title' => ['ar' => 'ركن القراية', 'en' => 'The reading corner'], 'starts_at' => null, 'ends_at' => null,
            'layers' => [$layer('scarf', self::product('sumu', 'scarf-mauve', 270)), $layer('bouquet', self::product('florea', 'bouquet-rose', 1)), $layer('book', self::product('rafeeq', 'book-7', 150))]], $over)]];
    }

    /** @return list<string>|null the keys that answer, or null when the look is not shown */
    private function shown(array $looks): ?array
    {
        $this->familyOn(['looks' => $looks]);
        $l = $this->getJson('/api/family')->assertOk()->json('looks.0');

        return $l ? array_column($l['layers'], 'key') : null;
    }

    public function test_a_look_is_given_with_what_each_piece_is_now(): void
    {
        $this->familyOn(['looks' => self::look()]);
        $l = $this->getJson('/api/family')->assertOk()->json('looks.0');
        $this->assertSame(['corner', 'ركن القراية', 'ركن هادي', 1120, 1400], [$l['slug'], $l['title']['ar'], $l['alt']['ar'], $l['width'], $l['height']]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', $l['v']);
        // this store's own piece is only named: its price comes from its own catalog
        $this->assertSame(['key' => 'bouquet', 'shop' => 'florea', 'id' => 'bouquet-rose', 'cat' => 'bouquets'], $l['layers'][1]);
        $this->assertSame(['sumu', 'scarf-mauve', 270], [$l['layers'][0]['shop'], $l['layers'][0]['product']['id'], $l['layers'][0]['product']['price']]);
    }

    public function test_it_comes_and_goes_with_its_switches_and_dates(): void
    {
        $all = ['scarf', 'bouquet', 'book'];
        $this->assertSame($all, $this->shown(self::look()));
        $this->assertNull($this->shown(['enabled' => false] + self::look()));
        $this->assertNull($this->shown(self::look(['enabled' => false])));
        $this->assertNull($this->shown(self::look(['starts_at' => now()->addMinute()->toIso8601String()])));
        $this->assertNull($this->shown(self::look(['ends_at' => now()->subMinute()->toIso8601String()])));
        $this->assertSame($all, $this->shown(self::look(['starts_at' => now()->toIso8601String(), 'ends_at' => now()->toIso8601String()])));
        // a hub that does not know looks yet changes nothing else
        $this->familyOn();
        $this->getJson('/api/family')->assertJsonPath('looks', [])->assertJsonPath('campaign.slug', 'mothers-day');
    }

    public function test_a_piece_that_is_off_gone_or_old_does_not_answer(): void
    {
        $old = now()->subHours(25)->toIso8601String();
        $this->assertSame(['bouquet', 'book'], $this->shown(self::look([], ['scarf' => ['enabled' => false]])));
        $this->assertSame(['bouquet', 'book'], $this->shown(self::look([], ['scarf' => ['product_refreshed_at' => $old]])));
        $this->assertSame(['bouquet', 'book'], $this->shown(self::look([], ['scarf' => ['product' => self::product('sumu', 'scarf-mauve', 270, ['available' => false])]])));
        $this->assertSame(['bouquet', 'book'], $this->shown(self::look([], ['scarf' => ['product' => null]])));
        // a piece drawn as one shop's is never another shop's product
        $this->assertSame(['bouquet', 'book'], $this->shown(self::look([], ['scarf' => ['product' => self::product('rafeeq', 'book-9', 90)]])));
        // fewer than two: no look at all
        $this->assertNull($this->shown(self::look([], ['scarf' => ['enabled' => false], 'book' => ['product_refreshed_at' => $old]])));
        Product::query()->whereKey('bouquet-rose')->update(['visible' => false]);
        $this->assertSame(['scarf', 'book'], $this->shown(self::look()));
    }

    public function test_a_store_without_the_files_ignores_the_look(): void
    {
        $this->assertNull($this->shown(self::look(['slug' => 'not-here'])));
        File::delete("{$this->dir}/family-looks/corner/book-800.webp");
        $this->assertNull($this->shown(self::look()));
        File::put("{$this->dir}/family-looks/corner/look.json", '{broken');
        $this->assertNull($this->shown(self::look()));
        $this->assertNull(FamilyLooks::files('../corner'));
    }

    public function test_the_pages_with_a_look(): void
    {
        $this->familyOn(['looks' => self::look(), 'campaign' => ['enabled' => false, 'picks' => []], 'bundles' => ['enabled' => false, 'items' => []]]);
        app(StorePages::class)->build($this->dir);
        $html = file_get_contents($this->dir.'/family/index.html');
        $this->assertStringContainsString('noindex, follow', $html);
        $look = substr($html, strpos($html, '<section class="fam-look"'), 6000);
        $this->assertStringContainsString('aspect-ratio:1120/1400', $look);
        $this->assertStringContainsString('صورة تخيّلية للتنسيق. شكل كل قطعة الحقيقي في صفحتها.', $look);
        $this->assertStringContainsString('data-part="bouquet-rose"', $look);
        $this->assertStringContainsString('https://sumuhijab.com/p/scarf-mauve?utm_source=family&amp;utm_medium=look&amp;utm_campaign=florea', $look);
        // the scene is this store's own picture; a piece in the list has its product's photo, and the cut-out only if that does not come
        preg_match_all('/<img [^>]*>/', substr($look, 0, strpos($look, '</section>')), $m);
        $this->assertCount(4, $m[0]);
        $this->assertStringContainsString('src="family-looks/corner/base-800.webp?v=', $m[0][0]);
        foreach ([['https://sumuhijab.com/img/scarf-mauve.webp', 'scarf'], ['assets/img/products/bouquet-rose-400.webp', 'bouquet'], ['https://rafeeqbooks.com/img/book-7.webp', 'book']] as $i => [$photo, $key]) {
            $this->assertStringContainsString("<img src=\"{$photo}\" data-cut=\"family-looks/corner/{$key}-800.webp?v=", $m[0][$i + 1]);
            $this->assertStringContainsString('loading="lazy" width="64" height="80" referrerpolicy="no-referrer" onerror="', $m[0][$i + 1]);
        }
        $this->assertStringContainsString('See it at Sumu', file_get_contents($this->dir.'/en/family/index.html'));
        // the card «يكمّل اختيارك» has no place kept on a page with a look; a product with no part in it keeps its card
        $this->assertStringNotContainsString('fam-slot', file_get_contents($this->dir.'/products/bouquet-rose.html'));
        $other = Product::query()->where('category_id', 'bouquets')->where('visible', true)->whereKeyNot('bouquet-rose')->value('id');
        $this->assertStringNotContainsString('fam-slot', file_get_contents("{$this->dir}/products/{$other}.html"), 'the same category');
        $this->assertStringContainsString('class="fam-slot m"', file_get_contents($this->dir.'/products/frame-classic.html'));
    }

    public function test_the_dashboard_saves_only_what_may_change(): void
    {
        $this->familyOn(['looks' => self::look()]);
        Http::fake(['https://rafeeqbooks.com/family/v1/admin/state' => Http::response(self::snapshot(['looks' => self::look()]))]);
        $admin = $this->actingAs(User::factory()->create());
        $admin->get('/admin/family')->assertOk()->assertSee('family-looks', false);
        $send = fn (array $item) => $admin->putJson('/admin/family', ['part' => 'looks', 'base_version' => 12, 'data' => ['enabled' => true, 'items' => [$item]]]);
        $item = ['slug' => 'corner', 'enabled' => true, 'title' => ['ar' => 'ركن', 'en' => ''], 'starts_at' => '', 'ends_at' => '2027-03-21', 'layers' => [['key' => 'scarf', 'enabled' => true, 'product' => ['id' => 'x']], ['key' => 'book', 'enabled' => true], ['key' => 'bouquet', 'enabled' => false]]];
        $send($item)->assertOk();
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->data()['looks'] === ['enabled' => true, 'items' => [['slug' => 'corner', 'enabled' => true, 'title' => ['ar' => 'ركن', 'en' => 'ركن'], 'starts_at' => null, 'ends_at' => '2027-03-21T23:59:59+02:00',
            'layers' => [['key' => 'scarf', 'enabled' => true], ['key' => 'book', 'enabled' => true], ['key' => 'bouquet', 'enabled' => false]]]]]);
        $item['layers'][1]['enabled'] = false;
        $send($item)->assertStatus(422)->assertJsonStructure(['errors' => ['items.0.layers']]);
    }

    public function test_the_looks_in_the_site_are_complete(): void
    {
        config(['florea.store_dir' => base_path('..')]);
        foreach (['reading-corner', 'outing-gift'] as $slug) {
            $files = FamilyLooks::files($slug);
            $this->assertNotNull($files, $slug);
            $look = json_decode(file_get_contents(base_path("../family-looks/{$slug}/look.json")), true);
            $this->assertCount(count($look['layers']), $files['layers']);
            foreach ($look['layers'] as $l) {
                if ($l['shop'] === 'florea') {
                    $this->assertTrue(Product::query()->whereKey($l['product'])->where('visible', true)->exists(), $l['product']);
                }
            }
        }
    }
}
