<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ea_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('ea_categories')->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('path')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('currency_pairs', function (Blueprint $table) {
            $table->id();
            $table->string('symbol')->unique();
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ea_ea_category', function (Blueprint $table) {
            $table->foreignId('ea_id')->constrained('eas')->cascadeOnDelete();
            $table->foreignId('ea_category_id')->constrained('ea_categories')->cascadeOnDelete();
            $table->primary(['ea_id', 'ea_category_id']);
        });

        Schema::create('currency_pair_ea', function (Blueprint $table) {
            $table->foreignId('currency_pair_id')->constrained('currency_pairs')->cascadeOnDelete();
            $table->foreignId('ea_id')->constrained('eas')->cascadeOnDelete();
            $table->primary(['currency_pair_id', 'ea_id']);
        });

        $this->seed();
    }

    /** Insert-if-missing by slug: never renames or reactivates existing rows. */
    private function seed(): void
    {
        $now = now();
        $cats = [
            ['forex-ea', 'forex-ea', 'Forex EA', null, 10],
            ['forex-ea-mt4', 'forex-ea/mt4', 'Meta Trader 4', 'forex-ea', 11],
            ['forex-ea-mt5', 'forex-ea/mt5', 'Meta Trader 5', 'forex-ea', 12],
            ['forex-indicator', 'forex-indicator', 'Forex Indicator', null, 20],
            ['forex-indicator-mt4', 'forex-indicator/mt4', 'MT4 Indicator', 'forex-indicator', 21],
            ['forex-indicator-mt5', 'forex-indicator/mt5', 'MT5 Indicator', 'forex-indicator', 22],
            ['low-drawdown-ea', 'low-drawdown-ea', 'Low Drawdown EA', null, 30],
            ['low-drawdown-ea-mt4', 'low-drawdown-ea/mt4', 'Meta Trader 4', 'low-drawdown-ea', 31],
            ['low-drawdown-ea-mt5', 'low-drawdown-ea/mt5', 'Meta Trader 5', 'low-drawdown-ea', 32],
            ['myfxbook-ea', 'myfxbook-ea', 'Myfxbook EA', null, 40],
            ['live-signal-ea', 'live-signal-ea', 'Live Signal EA', null, 50],
            ['source-code', 'source-code', 'Source Code', null, 60],
        ];
        foreach ($cats as [$slug, $path, $name, $parent, $sort]) {
            if (DB::table('ea_categories')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('ea_categories')->insert([
                'slug' => $slug, 'path' => $path, 'name' => $name, 'sort_order' => $sort, 'is_active' => true,
                'parent_id' => $parent ? DB::table('ea_categories')->where('slug', $parent)->value('id') : null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach (['XAUUSD' => 10, 'BTCUSD' => 20, 'EURUSD' => 30, 'GBPUSD' => 40, 'AUDCAD' => 50, 'XAGUSD' => 60] as $symbol => $sort) {
            $slug = strtolower($symbol);
            if (! DB::table('currency_pairs')->where('slug', $slug)->exists()) {
                DB::table('currency_pairs')->insert([
                    'symbol' => $symbol, 'slug' => $slug, 'sort_order' => $sort, 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_pair_ea');
        Schema::dropIfExists('ea_ea_category');
        Schema::dropIfExists('currency_pairs');
        Schema::dropIfExists('ea_categories');
    }
};
