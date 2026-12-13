<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «عائلة المتاجر» (docs/FAMILY.md). Everything starts switched off: settings.family_enabled is this store's own switch. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->boolean('family_enabled')->default(false));

        // one row: the last good copy of the hub's settings
        Schema::create('family_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->default(0);
            $table->longText('data')->nullable();
            $table->dateTime('fetched_at')->nullable();   // last pull that worked: the copy's age
            $table->dateTime('attempted_at')->nullable();
            $table->string('error')->nullable();
            $table->string('shown_hash', 40)->nullable(); // what the written pages were built from
        });

        // codes given to this store's customers: one per order and offer
        Schema::create('family_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedInteger('offer_id');
            $table->unsignedInteger('rev');
            $table->string('jti', 64);
            $table->string('token', 400);
            $table->dateTime('expires_at');
            $table->timestamp('created_at')->nullable();
            $table->unique(['order_id', 'offer_id']);
        });

        // codes used in this store. The unique pair is what stops a code from being used twice, even by two orders at the same moment
        Schema::create('family_redemptions', function (Blueprint $table) {
            $table->id();
            $table->string('iss', 20);
            $table->string('jti', 64);
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedInteger('offer_id');
            $table->unsignedInteger('rev');
            $table->unsignedInteger('amount')->default(0);
            $table->string('gift_label')->nullable();
            $table->string('title')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['iss', 'jti']);
        });

        Schema::table('orders', fn (Blueprint $table) => $table->unsignedInteger('family_discount')->default(0)->after('discount'));
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('family_discount'));
        Schema::dropIfExists('family_redemptions');
        Schema::dropIfExists('family_tokens');
        Schema::dropIfExists('family_snapshots');
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('family_enabled'));
    }
};
