<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the everyday crochet pieces (scarves, mitts, bags, book covers) and their three categories to a running shop.
 * Same rules as the world favourites migration, which it runs again; two pieces of that batch also move to the new categories.
 */
return new class extends Migration
{
    public function up(): void
    {
        (require __DIR__.'/2026_12_12_000007_add_world_favourites.php')->up();
        foreach (['acc-tote' => 'bags', 'acc-bookmark' => 'books'] as $id => $category) {
            DB::table('products')->where('id', $id)->where('category_id', 'plush')->update(['category_id' => $category]);
        }
    }

    public function down(): void
    {
        // Products may already be in orders or edited in the dashboard, so nothing is removed.
    }
};
