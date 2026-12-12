<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the "world favourites" pieces (roses, orchids, potted flowers, crochet plushies and charms) to a shop that is already running.
 * Only rows that do not exist yet are inserted; existing products keep everything but their place in the list,
 * and the "new" mark moves on from the previous batch to this one.
 * An empty shop is skipped: florea:import-catalog --if-empty fills it from the same file.
 */
return new class extends Migration
{
    public function up(): void
    {
        $file = base_path('../data/catalog.json');
        if (! DB::table('products')->exists() || ! is_file($file)) {
            return;
        }
        $catalog = json_decode(file_get_contents($file), true);

        DB::transaction(function () use ($catalog) {
            foreach ($catalog['categories'] as $i => $c) {
                DB::table('categories')->insertOrIgnore([
                    'id' => $c['id'], 'icon' => $c['icon'] ?? null, 'name_ar' => $c['ar'], 'name_en' => $c['en'], 'sort' => $i, 'visible' => true,
                ]);
                DB::table('categories')->where('id', $c['id'])->update(['sort' => $i]);
            }
            foreach ($catalog['products'] as $i => $p) {
                DB::table('products')->insertOrIgnore([
                    'id' => $p['id'], 'category_id' => $p['cat'], 'name_ar' => $p['ar'], 'name_en' => $p['en'],
                    'desc_ar' => $p['dAr'], 'desc_en' => $p['dEn'], 'price' => $p['price'], 'old_price' => $p['old'],
                    'best' => $p['best'], 'is_new' => $p['new'] ?? false, 'visible' => true, 'lead_days' => $p['leadDays'],
                    'images' => json_encode($p['images'], JSON_UNESCAPED_SLASHES), 'sort' => $i,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('products')->where('id', $p['id'])->update(['sort' => $i] + (($p['new'] ?? false) ? [] : ['is_new' => false]));
            }
        });
    }

    public function down(): void
    {
        // Products may already be in orders or edited in the dashboard, so nothing is removed.
    }
};
