<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DecemberProductsTest extends TestCase
{
    use RefreshDatabase;

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_12_000006_add_december_products.php'))->up();
    }

    public function test_running_shop_gets_the_new_pieces_and_keeps_its_own_edits(): void
    {
        Artisan::call('florea:import-catalog');
        Product::where('is_new', true)->forceDelete();
        Category::where('id', 'photo-bouquets')->delete();
        Product::find('bouquet-tulip')->update(['price' => 999, 'visible' => false]);
        Product::find('lamp-tulip')->delete();

        $this->runMigration();
        $this->runMigration(); // harmless when repeated

        $repo = json_decode(file_get_contents(base_path('../data/catalog.json')), true);
        $this->assertSame(count($repo['products']), Product::withTrashed()->count());
        $tulip = Product::find('bouquet-tulip');
        $this->assertSame(999, (int) $tulip->price);
        $this->assertFalse($tulip->visible);
        $this->assertNull(Product::find('lamp-tulip'));

        Product::withTrashed()->find('lamp-tulip')->restore();
        $tulip->update(['price' => collect($repo['products'])->firstWhere('id', 'bouquet-tulip')['price'], 'visible' => true]);
        $this->assertSame($repo, json_decode(app(CatalogExporter::class)->toJson(), true));
    }

    public function test_empty_shop_is_left_to_the_importer(): void
    {
        $this->runMigration();
        $this->assertSame(0, Product::count());
    }
}
