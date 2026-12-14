<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a piece costs the shop, for the dashboard's profit only: optional on the product, copied onto the order item when the order
 * is placed, so a later change never rewrites an old profit. Both start empty. Never in the catalog (App\Services\CatalogExporter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->unsignedInteger('cost')->nullable()->after('discount_percent'));
        Schema::table('order_items', fn (Blueprint $table) => $table->unsignedInteger('unit_cost')->nullable()->after('unit_price'));
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('unit_cost'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('cost'));
    }
};
