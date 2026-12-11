<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('whatsapp', 20)->default('201000000000');
            $table->string('instagram')->default('');
            $table->unsignedTinyInteger('deposit_percent')->default(50);
            $table->json('governorates');
            $table->string('promo_ar')->default('');
            $table->string('promo_en')->default('');
            $table->json('theme');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
