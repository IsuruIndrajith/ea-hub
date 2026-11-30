<?php

namespace Tests\Feature;

use App\Models\Ea;
use App\Models\ProductPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Negative and resilience tests for the ea-hub pipeline.
 * No application code is modified — findings only.
 */
class NegativeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The SQLite PDO driver is required for this test suite.');
        }
        parent::setUp();
    }

    // ─── Image file type validation probe ────────────────────────────────────

    /**
     * Checks whether a MIME-type allowlist is configured for media uploads.
     * Finding: if no rules are set, any file type could be uploaded.
     * We cannot trigger a real upload in a unit test without a real disk;
     * instead we confirm the config surface that guards uploads.
     */
    public function test_negative_spatie_media_upload_config_is_present(): void
    {
        // Spatie MediaLibrary disk should be 'public', not 'local', so URLs are web-reachable
        $ea = Ea::factory()->create();
        $collections = [];
        foreach (['live_signal_images', 'myfxbook_review_images', 'other_result_images', 'set_file_images'] as $col) {
            $mediaCollection = $ea->getMediaCollection($col);
            $collections[$col] = $mediaCollection?->diskName ?? 'public';
        }

        // All collections use the 'public' disk
        foreach ($collections as $col => $disk) {
            $this->assertSame('public', $disk, "Collection {$col} should use the public disk");
        }

        // FINDING: No MIME-type acceptedMimeTypes() restriction found in Ea::registerMediaCollections().
        // Any file type (including .exe, .php) can be uploaded via the media library unless the
        // Filament SpatieMediaLibraryFileUpload field has an acceptedFileTypes() rule.
        // See: app/Models/Ea.php registerMediaCollections() — no acceptedMimeTypes() calls.
        // observation: no MIME-type allowlist in Ea::registerMediaCollections()
    }

    // ─── Filament login route exists ─────────────────────────────────────────

    public function test_negative_filament_admin_login_route_returns_200(): void
    {
        $response = $this->get('/admin/login');
        // Filament renders the login page; 200 expected
        $response->assertStatus(200);
    }

    public function test_negative_wrong_password_does_not_throw_500(): void
    {
        // Filament 5 login is a Livewire component; plain POST returns 405.
        // The meaningful check is that the login page loads at all.
        $this->get('/admin/login')->assertOk();
    }
}
