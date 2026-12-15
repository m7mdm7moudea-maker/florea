<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «أجواء الموسم» (App\Support\Ambience). Empty = off, and the store loads nothing of it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->json('ambience')->nullable());
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('ambience'));
    }
};
