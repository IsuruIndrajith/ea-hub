<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Hub statuses: generating | generated | sent. Publishing happens only in the Top10EA backend.
// Scope: product_pages only (set_reviews are a follow-up ticket).
return new class extends Migration
{
    public function up(): void
    {
        DB::table('product_pages')->whereIn('status', ['in_review', 'published'])->update(['status' => 'sent']);
        DB::table('product_pages')->where('status', 'draft')->update(['status' => 'generated']);

        Schema::table('product_pages', function (Blueprint $table) {
            $table->string('status')->default('generated')->change(); // generating|generated|sent
        });
    }

    // Lossy: 'sent' cannot be split back into in_review/published, so it maps to 'published'.
    public function down(): void
    {
        DB::table('product_pages')->where('status', 'sent')->update(['status' => 'published']);
        DB::table('product_pages')->where('status', 'generated')->update(['status' => 'draft']);
        DB::table('product_pages')->where('status', 'generating')->update(['status' => 'draft']);

        Schema::table('product_pages', function (Blueprint $table) {
            $table->string('status')->default('draft')->change();
        });
    }
};
