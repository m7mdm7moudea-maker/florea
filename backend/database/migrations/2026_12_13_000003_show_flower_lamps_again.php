<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The flower lamps were hidden on 2026-12-12 (2026_12_12_000009); the owner asked for them back on 2026-12-13.
 * Nothing was deleted then, so the category is only switched on again. Products keep whatever the dashboard set.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('categories')->where('id', 'lamps')->update(['visible' => true]);
    }

    public function down(): void
    {
        DB::table('categories')->where('id', 'lamps')->update(['visible' => false]);
    }
};
