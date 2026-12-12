<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the roses, accessories and medals to a running shop, with the groups the new menu filters by.
 * Same rules as the world favourites migration, which it runs again. The flower lamps are hidden, not removed:
 * switch the category back on in the dashboard and they return as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'sub')) {
            Schema::table('products', fn (Blueprint $t) => $t->string('sub', 30)->nullable()->after('category_id'));
        }
        $file = base_path('../data/catalog.json');
        if (! DB::table('products')->exists() || ! is_file($file)) {
            return;
        }
        (require __DIR__.'/2026_12_12_000007_add_world_favourites.php')->up();

        DB::transaction(function () use ($file) {
            $catalog = json_decode(file_get_contents($file), true);
            DB::table('categories')->where('id', 'lamps')->update(['visible' => false]);
            DB::table('products')->whereIn('id', ['key-tulip', 'key-strawberry', 'key-sunflower', 'key-cat', 'acc-car', 'acc-scrunchie'])
                ->where('category_id', 'plush')->update(['category_id' => 'accessories']);
            foreach ($catalog['products'] as $p) {
                if ($p['sub'] ?? '') {
                    DB::table('products')->where('id', $p['id'])->where('category_id', $p['cat'])->whereNull('sub')->update(['sub' => $p['sub']]);
                }
            }
            DB::table('categories')->where('id', 'plush')->where('name_ar', 'دباديب وميداليات')->update(['name_ar' => 'دباديب وقطع كروشيه', 'name_en' => 'Plushies & crochet pieces']);
            // a most loved lamp left its place to the dozen of red roses
            DB::table('products')->where('id', 'bouquet-dozen')->update(['best' => true]);
            foreach ($catalog['occasions'] as $i => $o) {
                DB::table('occasions')->insertOrIgnore(['id' => $o['id'], 'name_ar' => $o['ar'], 'name_en' => $o['en'], 'sort' => $i]);
                DB::table('occasions')->where('id', $o['id'])->update(['sort' => $i]);
            }
        });
    }

    public function down(): void
    {
        // Products may already be in orders or edited in the dashboard, so nothing is removed.
    }
};
