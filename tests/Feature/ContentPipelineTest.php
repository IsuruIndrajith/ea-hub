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

    public function test_editing_a_sent_product_page_sets_it_back_to_generated(): void
    {
        $ea = Ea::factory()->create();
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent', 'intro' => 'old']);

        $page->update(['intro' => 'new content']);

        $this->assertSame('generated', $page->fresh()->status);
    }

    public function test_saving_published_set_review_without_touching_status_moves_to_in_review(): void
    {
        $ea = Ea::factory()->create();
        $review = SetReview::create(['ea_id' => $ea->id, 'status' => 'published', 'final_verdict' => 'old']);

        $review->update(['final_verdict' => 'updated verdict']);

        $this->assertSame('in_review', $review->fresh()->status);
    }

    public function test_explicit_status_change_from_sent_is_not_overridden(): void
    {
        // The send job sets status explicitly; the sent -> generated edit hook only fires when status is untouched.
        $ea = Ea::factory()->create();
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent']);

        $page->update(['status' => 'generating']);

        $this->assertSame('generating', $page->fresh()->status);
    }

    public function test_saving_a_generated_page_does_not_change_status(): void
    {
        $ea = Ea::factory()->create();
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'generated', 'intro' => 'old']);

        $page->update(['intro' => 'new content']);

        $this->assertSame('generated', $page->fresh()->status);
    }
}
