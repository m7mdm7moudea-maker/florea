<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the eight shawl bouquets (a crochet shawl rolled into one big rose and wrapped as a bouquet) to a running shop,
 * at the head of «شالات كروشيه», from data/catalog.json. Only rows that do not exist yet are inserted.
 * Unlike the earlier batches it touches nothing else: the dashboard's order, the "new" marks and what is shown or hidden
 * (the lamps) stay as the owner left them; the products after the new ones only move down to make room.
 * An empty shop is skipped: florea:import-catalog --if-empty fills it from the same file.
 */
return new class extends Migration
{
    private const PREFIX = 'shawlbq-';

    public function up(): void
    {
        $file = base_path('../data/catalog.json');
        if (! DB::table('products')->exists() || ! is_file($file)) {
            return;
        }
        $have = DB::table('products')->where('id', 'like', self::PREFIX.'%')->pluck('id')->all();
        $new = array_values(array_filter(
            json_decode(file_get_contents($file), true)['products'],
            fn ($p) => str_starts_with($p['id'], self::PREFIX) && ! in_array($p['id'], $have, true),
        ));
        if ($new === []) {
            return;
        }

        DB::transaction(function () use ($new) {
            DB::table('categories')->where('id', 'shawls')->exists() || DB::table('categories')->insert([
                'id' => 'shawls', 'icon' => null, 'name_ar' => 'شالات كروشيه', 'name_en' => 'Crochet shawls',
                'sort' => (int) DB::table('categories')->max('sort') + 1, 'visible' => true,
            ]);
            $at = DB::table('products')->where('category_id', 'shawls')->min('sort') ?? (int) DB::table('products')->max('sort') + 1;
            DB::table('products')->where('sort', '>=', $at)->increment('sort', count($new));
            foreach ($new as $i => $p) {
                DB::table('products')->insert([
                    'id' => $p['id'], 'category_id' => $p['cat'], 'sub' => ($p['sub'] ?? '') ?: null, 'name_ar' => $p['ar'], 'name_en' => $p['en'],
                    'desc_ar' => $p['dAr'], 'desc_en' => $p['dEn'], 'price' => $p['price'], 'old_price' => $p['old'],
                    'best' => $p['best'], 'is_new' => $p['new'] ?? false, 'visible' => true, 'lead_days' => $p['leadDays'],
                    'images' => json_encode($p['images'], JSON_UNESCAPED_SLASHES), 'sort' => $at + $i,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Products may already be in orders or edited in the dashboard, so nothing is removed.
    }
};
