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

    /** Eight shawl bouquets, 2026-12-13: inserted on their own, nothing else is touched. */
    private const SHAWL_BOUQUETS = '2026_12_13_000005_add_shawl_bouquets';

    /** Names and descriptions in the words people search with, 2026-12-13: only texts nobody edited. */
    private const TEXTS = '2026_12_13_000006_describe_products_in_search_words';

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

    public function test_the_shawl_bouquets_join_a_running_shop_and_nothing_else_moves(): void
    {
        $repo = json_decode(file_get_contents(base_path('../data/catalog.json')), true);
        Artisan::call('florea:import-catalog');
        Product::where('id', 'like', 'shawlbq-%')->forceDelete();
        Product::find('bouquet-tulip')->update(['price' => 999]);
        Product::find('lamp-bud')->update(['visible' => false]);
        Product::find('shawl-plum')->update(['sort' => Product::find('shawl-ivory')->sort - 1]); // the owner's own order
        $new = Product::where('is_new', true)->pluck('id')->sort()->values()->all();

        $this->runMigration(self::SHAWL_BOUQUETS);
        $this->runMigration(self::SHAWL_BOUQUETS); // harmless when repeated

        $this->assertSame(count($repo['products']), Product::count());
        $this->assertSame(8, Product::where('id', 'like', 'shawlbq-%')->where('visible', true)->where('is_new', true)->count());
        $this->assertSame(1090, (int) Product::find('shawlbq-ruby')->price);
        $this->assertSame(999, (int) Product::find('bouquet-tulip')->price);
        $this->assertFalse(Product::find('lamp-bud')->visible);
        $this->assertSame($new, Product::where('is_new', true)->where('id', 'not like', 'shawlbq-%')->pluck('id')->sort()->values()->all());
        $shawls = Product::where('category_id', 'shawls')->orderBy('sort')->orderBy('id')->pluck('id')->all();
        $this->assertSame(collect($repo['products'])->pluck('id')->filter(fn ($id) => str_starts_with($id, 'shawlbq-'))->values()->all(), array_slice($shawls, 0, 8));
        $this->assertSame(['shawl-plum', 'shawl-ivory'], array_slice($shawls, 8, 2));
        $this->assertSame(Product::count(), Product::distinct()->count('sort'));

        Product::find('bouquet-tulip')->update(['price' => collect($repo['products'])->firstWhere('id', 'bouquet-tulip')['price']]);
        Product::find('lamp-bud')->update(['visible' => true]);
        Product::find('shawl-plum')->delete();
        $this->assertSame(collect($repo['products'])->where('id', '!=', 'shawl-plum')->values()->all(), json_decode(app(CatalogExporter::class)->toJson(), true)['products']);
    }

    public function test_old_texts_become_the_new_ones_and_the_owners_stay(): void
    {
        $repo = json_decode(file_get_contents(base_path('../data/catalog.json')), true);
        $texts = json_decode(file_get_contents(database_path('data/2026_12_13_product_texts.json')), true);
        Artisan::call('florea:import-catalog');
        foreach ($texts as $id => $fields) {
            Product::findOrFail($id)->update(array_map(fn ($text) => $text[0], $fields));
        }
        $this->assertNotSame($repo['products'], json_decode(app(CatalogExporter::class)->toJson(), true)['products']);
        Product::find('bouquet-royal')->update(['name_ar' => 'اسم كتبته صاحبة المحل', 'price' => 999, 'visible' => false]);
        Product::find('bouquet-sky')->update(['desc_ar' => $texts['bouquet-sky']['desc_ar'][0].' ']); // one character is an edit too

        $this->runMigration(self::TEXTS);
        $this->runMigration(self::TEXTS); // harmless when repeated

        $royal = Product::find('bouquet-royal');
        $this->assertSame('اسم كتبته صاحبة المحل', $royal->name_ar);
        $this->assertSame($texts['bouquet-royal']['name_en'][1], $royal->name_en); // field by field
        $this->assertSame([999, false], [(int) $royal->price, $royal->visible]);
        $this->assertSame($texts['bouquet-sky']['desc_ar'][0].' ', Product::find('bouquet-sky')->desc_ar);

        $mine = collect($repo['products'])->keyBy('id');
        $royal->update(['name_ar' => $mine['bouquet-royal']['ar'], 'price' => $mine['bouquet-royal']['price'], 'visible' => true]);
        Product::find('bouquet-sky')->update(['desc_ar' => $mine['bouquet-sky']['dAr']]);
        $this->assertSame($repo, json_decode(app(CatalogExporter::class)->toJson(), true));
    }

    public function test_empty_shop_is_left_to_the_importer(): void
    {
        foreach ([...self::MIGRATIONS, self::SHAWL_BOUQUETS, self::TEXTS] as $name) {
            $this->runMigration($name);
        }
        $this->assertSame(0, Product::count());
    }
}
