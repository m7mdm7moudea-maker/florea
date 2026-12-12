<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The migrations that add a batch of products to the running shop from data/catalog.json. */
class DecemberProductsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATIONS = ['2026_12_12_000006_add_december_products', '2026_12_12_000007_add_world_favourites'];

    private function runMigration(string $name): void
    {
        (require database_path("migrations/$name.php"))->up();
    }

    public function test_running_shop_gets_the_new_pieces_and_keeps_its_own_edits(): void
    {
        $repo = json_decode(file_get_contents(base_path('../data/catalog.json')), true);
        foreach (self::MIGRATIONS as $name) {
            Artisan::call('florea:import-catalog');
            Product::where('is_new', true)->forceDelete();
            Category::whereIn('id', ['pots', 'plush'])->delete();
            Product::find('bouquet-tulip')->update(['price' => 999, 'visible' => false]);
            Product::find('lamp-tulip')->delete();

            $this->runMigration($name);
            $this->runMigration($name); // harmless when repeated

            $this->assertSame(count($repo['products']), Product::withTrashed()->count());
            $tulip = Product::find('bouquet-tulip');
            $this->assertSame(999, (int) $tulip->price);
            $this->assertFalse($tulip->visible);
            $this->assertNull(Product::find('lamp-tulip'));

            Product::withTrashed()->find('lamp-tulip')->restore();
            $tulip->update(['price' => collect($repo['products'])->firstWhere('id', 'bouquet-tulip')['price'], 'visible' => true]);
            $this->assertSame($repo, json_decode(app(CatalogExporter::class)->toJson(), true));
        }
    }

    public function test_the_new_mark_moves_to_the_latest_batch(): void
    {
        Artisan::call('florea:import-catalog');
        Product::where('id', 'glow-lily')->update(['is_new' => true]);
        $this->runMigration(self::MIGRATIONS[1]);
        $this->assertFalse(Product::find('glow-lily')->is_new);
        $this->assertTrue(Product::find('bouquet-grand')->is_new);
    }

    public function test_empty_shop_is_left_to_the_importer(): void
    {
        foreach (self::MIGRATIONS as $name) {
            $this->runMigration($name);
        }
        $this->assertSame(0, Product::count());
    }
}
