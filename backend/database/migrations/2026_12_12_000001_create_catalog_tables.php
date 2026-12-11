<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->string('id', 60)->primary();
            $table->string('icon', 60)->nullable();
            $table->string('name_ar');
            $table->string('name_en');
            $table->integer('sort')->default(0);
            $table->boolean('visible')->default(true);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->string('id', 60)->primary();
            $table->string('category_id', 60);
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('desc_ar');
            $table->text('desc_en');
            $table->unsignedInteger('price');
            $table->unsignedInteger('old_price')->nullable();
            $table->boolean('best')->default(false);
            $table->boolean('visible')->default(true);
            $table->unsignedTinyInteger('lead_days')->default(3);
            $table->json('images');
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('category_id')->references('id')->on('categories');
        });

        Schema::create('occasions', function (Blueprint $table) {
            $table->string('id', 60)->primary();
            $table->string('name_ar');
            $table->string('name_en');
            $table->integer('sort')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occasions');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
