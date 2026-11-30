<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// No external import path exists that calls Ea::updateOrCreate() with untrusted data,
// so checkout fields cannot be overwritten by an import. See CheckoutFieldsTest for coverage.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eas', function (Blueprint $table) {
            $table->string('checkout_product_id')->nullable()->index()->after('product_page_url');
            $table->string('checkout_variation_id')->nullable()->after('checkout_product_id');
            $table->text('checkout_notes')->nullable()->after('checkout_variation_id');
        });
    }

    public function down(): void
    {
        Schema::table('eas', function (Blueprint $table) {
            $table->dropColumn(['checkout_product_id', 'checkout_variation_id', 'checkout_notes']);
        });
    }
};
