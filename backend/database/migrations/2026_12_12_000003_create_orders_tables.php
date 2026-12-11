<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->uuid('client_ref')->nullable()->unique();
            $table->string('source', 20);
            $table->string('status', 20)->default('new')->index();
            $table->string('customer_name');
            $table->string('phone', 11)->index();
            $table->string('governorate');
            $table->text('address')->nullable();
            $table->date('wanted_date')->nullable();
            $table->date('due_date');
            $table->boolean('rush')->default(false);
            $table->unsignedInteger('shipping_fee')->default(0);
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('deposit_due')->default(0);
            $table->boolean('price_pending')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('product_id', 60)->nullable();
            $table->string('name_snapshot');
            $table->unsignedInteger('unit_price')->nullable();
            $table->unsignedTinyInteger('qty')->default(1);
            $table->string('colors')->nullable();
            $table->string('card_text')->nullable();
            $table->string('photo_path')->nullable();
            $table->json('spec')->nullable();

            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
