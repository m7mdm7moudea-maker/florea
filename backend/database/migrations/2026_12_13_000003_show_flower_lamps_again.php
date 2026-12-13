<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The flower lamps were hidden on 2026-12-12 (2026_12_12_000009). On 2026-12-13 the owner asked for the easy ones
 * back: the crochet covers that sit over a ready lamp and hide the bulb, and the two small bud night lights.
 * Nothing is deleted: the other lamps stay in the dashboard, switched off one by one, and can be shown from there.
 */
return new class extends Migration
{
    /** Easy to make in a small workshop: a crochet cover over the bulb, or a single closed bud around it. */
    private const BACK = ['clamp-lace', 'clamp-granny', 'clamp-mushroom', 'clamp-tulip', 'glow-bud', 'lamp-bud'];

    public function up(): void
    {
        DB::transaction(function () {
            DB::table('products')->where('category_id', 'lamps')->whereNotIn('id', self::BACK)->update(['visible' => false]);
            DB::table('products')->where('category_id', 'lamps')->whereIn('id', self::BACK)->update(['visible' => true]);
            DB::table('categories')->where('id', 'lamps')->update(['visible' => true]);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('categories')->where('id', 'lamps')->update(['visible' => false]);
            DB::table('products')->where('category_id', 'lamps')->update(['visible' => true]);
        });
    }
};
