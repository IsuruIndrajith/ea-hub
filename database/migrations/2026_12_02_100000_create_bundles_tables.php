<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bundles', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['membership', 'bundle']);
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('short_description')->nullable();
            $table->longText('long_description')->nullable();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->unsignedInteger('price_cents')->nullable();
            $table->string('checkout_product_id', 20)->nullable();
            $table->string('checkout_variation_id', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bundle_ea', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ea_id')->constrained('eas')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unique(['bundle_id', 'ea_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bundle_ea');
        Schema::dropIfExists('bundles');
    }
};
