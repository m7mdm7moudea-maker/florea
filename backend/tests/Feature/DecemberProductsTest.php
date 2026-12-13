<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Services\CatalogExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The migrations that add a batch of products to the running shop from data/catalog.json. */
class DecemberProductsTest extends TestCase
{
    use RefreshDatabase;

    /** Fills the product groups too, so on a real shop it always runs after the others. */
    private const LATEST = '2026_12_12_000009_add_accessories_and_medals';

    /** The six easy lamps shown again on 2026-12-13, after LATEST had hidden the category. */
    private const LAMPS_BACK = '2026_12_13_000003_show_flower_lamps_again';

    private const MIGRATIONS = ['2026_12_12_000006_add_december_products', '2026_12_12_000007_add_world_favourites', '2026_12_12_000008_add_everyday_crochet', self::LATEST];

    private function runMigration(string $name): void
    {
        (require database_path("migrations/$name.php"))->up();
    }

    public function test_running_shop_gets_the_new_pieces_and_keeps_its_own_edits(): void
    {
        $repo = json_decode(file_get_contents(base_path('../data/catalog.json')), true);
        foreach (self::MIGRATIONS as $name) {
            Artisan::call('florea:import-catalog');
            Product::where('is_new', true)->orWhereIn('category_id', ['accessories', 'medals'])->forceDelete();
            Category::whereIn('id', ['accessories', 'medals'])->delete();
            Product::find('bouquet-tulip')->update(['price' => 999, 'visible' => false]);
            Product::find('frame-classic')->delete();

            $this->runMigration($name);
            $this->runMigration($name); // harmless when repeated
            $this->runMigration(self::LATEST);
            $this->runMigration(self::LAMPS_BACK); // on the real shop it follows, and the repo catalog has the six lamps again

            $this->assertSame(count($repo['products']), Product::withTrashed()->count());
            $tulip = Product::find('bouquet-tulip');
            $this->assertSame(999, (int) $tulip->price);
            $this->assertFalse($tulip->visible);
            $this->assertNull(Product::find('frame-classic'));

            Product::withTrashed()->find('frame-classic')->restore();
            $tulip->update(['price' => collect($repo['products'])->firstWhere('id', 'bouquet-tulip')['price'], 'visible' => true]);
            $this->assertSame($repo, json_decode(app(CatalogExporter::class)->toJson(), true));
        }
    }

    public function test_the_new_mark_moves_to_the_latest_batch(): void
    {
        Artisan::call('florea:import-catalog');
        Product::where('id', 'bouquet-grand')->update(['is_new' => true]);
        $this->runMigration(self::MIGRATIONS[1]);
        $this->assertFalse(Product::find('bouquet-grand')->is_new);
        $this->assertTrue(Product::find('rose-tea')->is_new);
    }

    public function test_two_pieces_move_to_the_crochet_categories(): void
    {
        Artisan::call('florea:import-catalog');
        Product::whereIn('id', ['acc-tote', 'acc-bookmark'])->update(['category_id' => 'plush']);
        $this->runMigration(self::MIGRATIONS[2]);
        $this->assertSame('bags', Product::find('acc-tote')->category_id);
        $this->assertSame('books', Product::find('acc-bookmark')->category_id);
    }

    public function test_the_lamps_are_hidden_but_kept_and_the_key_charms_move(): void
    {
        Artisan::call('florea:import-catalog');
        Category::updateOrCreate(['id' => 'lamps'], ['name_ar' => 'أباجورات ورد', 'name_en' => 'Flower lamps', 'sort' => 3]);
        Category::find('plush')->update(['name_ar' => 'دباديب وميداليات']);
        Product::where('id', 'key-cat')->update(['category_id' => 'plush', 'sub' => null]);
        Product::where('id', 'frame-classic')->update(['category_id' => 'lamps']);
        Occasion::find('newborn')->delete();
        $this->runMigration(self::LATEST);

        $this->assertFalse(Category::find('lamps')->visible);
        $this->assertTrue(Product::find('frame-classic')->visible);
        $this->assertNotContains('frame-classic', array_column(app(CatalogExporter::class)->toArray()['products'], 'id'));
        $this->assertSame(['accessories', 'keys'], [Product::find('key-cat')->category_id, Product::find('key-cat')->sub]);
        $this->assertSame('دباديب وقطع كروشيه', Category::find('plush')->name_ar);
        $this->assertNotNull(Occasion::find('newborn'));

        Category::find('lamps')->update(['visible' => true]); // the dashboard switch brings them back, and nothing hides them again
        $this->assertContains('frame-classic', array_column(app(CatalogExporter::class)->toArray()['products'], 'id'));
    }

    public function test_only_the_six_easy_lamps_come_back(): void
    {
        Artisan::call('florea:import-catalog');
        Product::where('id', 'frame-classic')->update(['category_id' => 'lamps']); // stands in for a lamp that stays hidden
        $this->runMigration(self::LATEST);
        $this->assertFalse(Category::find('lamps')->visible);

        $this->runMigration(self::LAMPS_BACK);

        $shown = collect(app(CatalogExporter::class)->toArray()['products'])->where('cat', 'lamps')->pluck('id')->sort()->values()->all();
        $this->assertSame(['clamp-granny', 'clamp-lace', 'clamp-mushroom', 'clamp-tulip', 'glow-bud', 'lamp-bud'], $shown);
        $this->assertFalse(Product::find('frame-classic')->visible);
    }

    public function test_empty_shop_is_left_to_the_importer(): void
    {
        foreach (self::MIGRATIONS as $name) {
            $this->runMigration($name);
        }
        $this->assertSame(0, Product::count());
    }
}
