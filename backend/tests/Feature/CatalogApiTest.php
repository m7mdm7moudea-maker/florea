<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Services\CatalogExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private function repoCatalog(): array
    {
        return json_decode(file_get_contents(base_path('../data/catalog.json')), true);
    }

    public function test_import_then_export_reproduces_repo_catalog_byte_for_byte(): void
    {
        Artisan::call('florea:import-catalog');

        $repo = $this->repoCatalog();
        $this->assertSame(count($repo['products']), Product::count());
        $this->assertSame(count($repo['categories']), Category::count());
        $this->assertSame(count($repo['occasions']), Occasion::count());

        $expected = str_replace("\r\n", "\n", file_get_contents(base_path('../data/catalog.json')));
        $actual = app(CatalogExporter::class)->toJson();
        if (! isset($repo['settings']['theme'])) {
            $data = app(CatalogExporter::class)->toArray();
            unset($data['settings']['theme']);
            $actual = app(CatalogExporter::class)->encode($data);
        }
        $this->assertSame($expected, $actual);
    }

    public function test_api_catalog_hides_hidden_deleted_and_hidden_category_products(): void
    {
        Artisan::call('florea:import-catalog');
        $repo = $this->repoCatalog();
        Product::find('bouquet-rose')->update(['visible' => false]);
        Product::find('frame-classic')->delete();
        Category::find('shawls')->update(['visible' => false]);

        $ids = collect($this->getJson('/api/catalog')->json('products'))->pluck('id');

        $this->assertNotContains('bouquet-rose', $ids);
        $this->assertNotContains('frame-classic', $ids);
        $this->assertNotContains('shawl-ivory', $ids);
        $expected = collect($repo['products'])->filter(
            fn ($p) => ! in_array($p['id'], ['bouquet-rose', 'frame-classic']) && $p['cat'] !== 'shawls'
        )->count();
        $this->assertCount($expected, $ids);
        $this->assertNotContains('shawls', collect($this->getJson('/api/catalog')->json('categories'))->pluck('id'));
    }

    public function test_catalog_includes_theme_and_cache_headers(): void
    {
        Artisan::call('florea:import-catalog');

        $res = $this->getJson('/api/catalog');
        $res->assertOk()->assertJsonStructure(['settings' => ['theme' => ['mood', 'season', 'scheme', 'hero']]]);
        $this->assertStringContainsString('max-age=60', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $res->headers->get('Cache-Control'));
    }

    public function test_import_if_empty_does_not_overwrite_admin_edits(): void
    {
        Artisan::call('florea:import-catalog');
        Product::find('bouquet-tulip')->update(['price' => 999]);
        Artisan::call('florea:import-catalog', ['--if-empty' => true]);

        $this->assertSame(999, Product::find('bouquet-tulip')->price);
    }

    public function test_import_is_idempotent_and_defaults_theme(): void
    {
        $catalog = $this->repoCatalog();
        unset($catalog['settings']['theme']);
        $importer = app(\App\Services\CatalogImporter::class);
        $importer->import($catalog);
        $importer->import($catalog);

        $this->assertSame(count($catalog['products']), Product::count());
        $this->assertSame(config('florea.theme.default'), \App\Models\Setting::current()->theme);
        $this->assertSame(1, \App\Models\Setting::count());
    }

    public function test_cors_allows_store_origin_only(): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:8140'])->get('/api/catalog')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8140');
        $this->withHeaders(['Origin' => 'https://evil.example'])->get('/api/catalog')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_preflight_options_from_store_origin_is_allowed(): void
    {
        $res = $this->options('/api/catalog', [], [
            'Origin' => 'http://localhost:8140',
            'Access-Control-Request-Method' => 'GET',
        ]);

        $res->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8140');
        $methods = $res->headers->get('Access-Control-Allow-Methods');
        $this->assertStringContainsString('GET', $methods);
        $this->assertStringContainsString('POST', $methods);
        $this->assertSame('false', $res->headers->get('Access-Control-Allow-Credentials', 'false'));
    }

    public function test_preflight_options_from_other_origin_gets_no_cors_header(): void
    {
        $this->options('/api/catalog', [], [
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'GET',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_cacheable_catalog_varies_on_origin(): void
    {
        foreach ([[], ['Origin' => 'http://localhost:8140'], ['Origin' => 'https://evil.example']] as $headers) {
            $res = $this->withHeaders($headers)->get('/api/catalog');
            $this->assertStringContainsString('public', $res->headers->get('Cache-Control'));
            $this->assertContains('origin', array_map('strtolower', array_map('trim', explode(',', implode(',', $res->headers->all('vary'))))));
        }
    }
}
