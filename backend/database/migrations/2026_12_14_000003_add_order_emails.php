<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Order emails (App\Mail\ShopMails, docs/REPORTS-AND-MAIL.md): the customer's optional address on the order, the switches and the
 * two addresses in `settings.mail` (null = the defaults), and two tables:
 * - order_mails: one row per order and email, the guard that sends each email once. Kept for good
 * - mail_logs: what the dashboard shows, with the address masked. Pruned after 90 days
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->string('email', 190)->nullable()->after('phone'));
        Schema::table('settings', fn (Blueprint $table) => $table->json('mail')->nullable());

        Schema::create('order_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('key', 40);
            $table->timestamp('created_at')->nullable();
            $table->unique(['order_id', 'key']);
        });

        Schema::create('mail_logs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40);
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('recipient', 190); // masked: sa***@gmail.com
            $table->string('status', 10); // sent | failed | logged (no real mailer: nobody got it)
            $table->boolean('test')->default(false);
            $table->string('error', 190)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_logs');
        Schema::dropIfExists('order_mails');
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('mail'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('email'));
    }
};
