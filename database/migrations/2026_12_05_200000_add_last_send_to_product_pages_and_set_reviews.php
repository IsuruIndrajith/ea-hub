<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['product_pages', 'set_reviews'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->timestamp('last_sent_at')->nullable();
                $t->boolean('last_send_ok')->nullable();
                $t->string('last_send_message', 500)->nullable();
            });
        }

        // Prefill values for the next product page send (only written after a successful send).
        Schema::table('product_pages', function (Blueprint $t) {
            $t->unsignedInteger('last_send_price_cents')->nullable();
            $t->unsignedInteger('last_send_sale_price_cents')->nullable();
            $t->unsignedSmallInteger('last_send_hue')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['product_pages', 'set_reviews'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['last_sent_at', 'last_send_ok', 'last_send_message']));
        }
        Schema::table('product_pages', fn (Blueprint $t) => $t->dropColumn(['last_send_price_cents', 'last_send_sale_price_cents', 'last_send_hue']));
    }
};
