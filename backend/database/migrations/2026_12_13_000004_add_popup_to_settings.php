<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The first-visit popup, edited from «المزيد ← نافذة العروض» (App\Support\Popup). Nullable: an empty value is today's
 * popup exactly (the photo of the bouquet-and-letter set), so nothing changes on the live store until the admin saves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->json('popup')->nullable());
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('popup'));
    }
};
