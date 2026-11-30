<?php

namespace Tests\Feature;

use App\Models\Ea;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The SQLite PDO driver is required for this test suite.');
        }

        parent::setUp();
    }

    public function test_ea_slug_and_keyword_fields_are_persisted(): void
    {
        $ea = Ea::factory()->create([
            'name' => 'Atlas Trend EA',
            'version' => '2.1',
            'primary_keywords' => ['trend trading'],
        ]);

        $this->assertSame('atlas-trend-ea-21', $ea->slug);
        $this->assertSame(['trend trading'], $ea->fresh()->primary_keywords);
    }

    public function test_ea_can_be_created_with_only_its_name(): void
    {
        $ea = Ea::query()->create(['name' => 'Minimal EA']);

        $this->assertSame('Minimal EA', $ea->fresh()->name);
        $this->assertNull($ea->fresh()->version);
        $this->assertNull($ea->fresh()->vendor_url);
        $this->assertNull($ea->fresh()->primary_keywords);
        $this->assertCount(0, $ea->signals);
    }

    public function test_only_active_users_with_hub_roles_can_access_the_panel(): void
    {
        $this->seed(RoleSeeder::class);

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $panel = \Mockery::mock(Panel::class);
        $this->assertTrue($editor->canAccessPanel($panel));

        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole('admin');
        $this->assertFalse($inactive->canAccessPanel($panel));

        $unassigned = User::factory()->create(['is_active' => true]);
        $this->assertFalse($unassigned->canAccessPanel($panel));
    }

    // ─── Stage 2.2: Duplicate slug gets numeric suffix ────────────────────────

    public function test_duplicate_slug_gets_numeric_suffix(): void
    {
        $ea1 = Ea::create(['name' => 'Gold Titan', 'version' => 'v10']);
        $ea2 = Ea::create(['name' => 'Gold Titan', 'version' => 'v1.0']);

        $this->assertSame('gold-titan-v10', $ea1->slug);
        $this->assertSame('gold-titan-v10-2', $ea2->slug);
    }

    // ─── Stage 2.3: vendor_url and vendor_link stay in sync ──────────────────

    public function test_setting_vendor_url_syncs_vendor_link(): void
    {
        $ea = Ea::create(['name' => 'Test EA', 'vendor_url' => 'https://example.com/ea']);

        $this->assertSame('https://example.com/ea', $ea->vendor_url);
        $this->assertSame('https://example.com/ea', $ea->vendor_link);
    }

    public function test_setting_vendor_link_syncs_vendor_url(): void
    {
        $ea = Ea::create(['name' => 'Test EA', 'vendor_link' => 'https://example.com/link']);

        $this->assertSame('https://example.com/link', $ea->vendor_url);
        $this->assertSame('https://example.com/link', $ea->vendor_link);
    }

    // ─── Stage 2.4: JSON array columns round-trip ────────────────────────────

    public function test_json_array_columns_round_trip_through_db(): void
    {
        $ea = Ea::create([
            'name'               => 'Array EA',
            'supported_pairs'    => ['EURUSD', 'GBPUSD'],
            'primary_keywords'   => ['scalper', 'eurusd ea'],
            'secondary_keywords' => ['low drawdown', 'hedging'],
        ]);

        $fresh = $ea->fresh();
        $this->assertIsArray($fresh->supported_pairs);
        $this->assertSame(['EURUSD', 'GBPUSD'], $fresh->supported_pairs);
        $this->assertIsArray($fresh->primary_keywords);
        $this->assertSame(['scalper', 'eurusd ea'], $fresh->primary_keywords);
        $this->assertIsArray($fresh->secondary_keywords);
        $this->assertSame(['low drawdown', 'hedging'], $fresh->secondary_keywords);
    }

    // ─── Stage 2.5: created_by when authenticated ────────────────────────────

    public function test_created_by_is_set_when_user_is_authenticated(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        $ea = Ea::create(['name' => 'Auth EA', 'version' => 'v1.0']);

        $this->assertSame($user->id, $ea->fresh()->created_by);
    }

    // ─── Stage 2.6: Soft delete hides Ea from default queries ────────────────

    public function test_soft_delete_hides_ea_from_default_queries(): void
    {
        $ea = Ea::create(['name' => 'Deleted EA']);
        $id = $ea->id;

        $ea->delete();

        $this->assertNull(Ea::find($id));
        $this->assertNotNull(Ea::withTrashed()->find($id));
    }
}
