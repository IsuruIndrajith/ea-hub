<?php

namespace Tests\Feature;

use App\Models\Ea;
use App\Models\ProductPage;
use App\Models\SetReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The SQLite PDO driver is required for this test suite.');
        }

        parent::setUp();
    }

    // ─── Import idempotency ───────────────────────────────────────────────────

    public function test_applying_draft_twice_updates_existing_product_page_record(): void
    {
        $ea = Ea::factory()->create();

        ProductPage::updateOrCreate(['ea_id' => $ea->id], ['status' => 'generated', 'short_description' => 'first run']);
        ProductPage::updateOrCreate(['ea_id' => $ea->id], ['status' => 'generated', 'short_description' => 'second run']);

        $this->assertSame(1, ProductPage::where('ea_id', $ea->id)->count());
        $this->assertSame('second run', ProductPage::where('ea_id', $ea->id)->value('short_description'));
    }

    public function test_applying_draft_twice_updates_existing_set_review_record(): void
    {
        $ea = Ea::factory()->create();

        SetReview::updateOrCreate(['ea_id' => $ea->id], ['status' => 'generated', 'recommended_meta_title' => 'first run']);
        SetReview::updateOrCreate(['ea_id' => $ea->id], ['status' => 'generated', 'recommended_meta_title' => 'second run']);

        $this->assertSame(1, SetReview::where('ea_id', $ea->id)->count());
        $this->assertSame('second run', SetReview::where('ea_id', $ea->id)->value('recommended_meta_title'));
    }

    // ─── Status workflow auto-transition ─────────────────────────────────────

    public function test_saving_published_product_page_without_touching_status_moves_to_in_review(): void
    {
        $ea = Ea::factory()->create();
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'published', 'intro' => 'old']);

        $page->update(['intro' => 'new content']);

        $this->assertSame('in_review', $page->fresh()->status);
    }

    public function test_saving_published_set_review_without_touching_status_moves_to_in_review(): void
    {
        $ea = Ea::factory()->create();
        $review = SetReview::create(['ea_id' => $ea->id, 'status' => 'published', 'final_verdict' => 'old']);

        $review->update(['final_verdict' => 'updated verdict']);

        $this->assertSame('in_review', $review->fresh()->status);
    }

    public function test_job_transitioning_from_in_review_to_published_is_not_blocked(): void
    {
        // SyncProductToStore sets status=published after a successful sync.
        // The record is in_review at that point (the publish action's visible() guard enforces it),
        // so getOriginal('status') is 'in_review', not 'published' — auto-transition guard never fires.
        $ea = Ea::factory()->create();
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'in_review']);

        $page->update(['status' => 'published']);

        $this->assertSame('published', $page->fresh()->status);
    }

    public function test_saving_non_published_page_does_not_change_status(): void
    {
        $ea = Ea::factory()->create();
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'in_review', 'intro' => 'old']);

        $page->update(['intro' => 'new content']);

        $this->assertSame('in_review', $page->fresh()->status);
    }
}
