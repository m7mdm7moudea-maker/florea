<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «قياس الزيارات والمبيعات»: Meta's pixel and the GA4 Measurement ID. Empty = the store loads nothing of either (assets/js/measure.js). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('pixel_id', 20)->nullable();
            $table->string('ga4_id', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn(['pixel_id', 'ga4_id']));
    }
};
