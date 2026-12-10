<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RenameXagusdPairTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_xagusd_pair_becomes_usdjpy_and_keeps_its_id(): void
    {
        // Fresh installs seed USDJPY directly; older databases are renamed by the migration below.
        $this->assertSame(0, DB::table('currency_pairs')->where('slug', 'xagusd')->count());
        $row = DB::table('currency_pairs')->where('slug', 'usdjpy')->first();
        $this->assertSame('USDJPY', $row->symbol);
        $this->assertSame(60, (int) $row->sort_order);

        // An older database that still has XAGUSD is renamed in place, keeping the row id.
        DB::table('currency_pairs')->where('id', $row->id)->update(['symbol' => 'XAGUSD', 'slug' => 'xagusd']);
        $m = require database_path('migrations/2026_12_10_100000_rename_xagusd_pair_to_usdjpy.php');
        $m->up();
        $m->up(); // idempotent
        $after = DB::table('currency_pairs')->where('id', $row->id)->first();
        $this->assertSame(['USDJPY', 'usdjpy'], [$after->symbol, $after->slug]);
        $this->assertSame(0, DB::table('currency_pairs')->where('slug', 'xagusd')->count());
    }
}
