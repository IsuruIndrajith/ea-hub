<?php

namespace Tests\Feature;

use App\Actions\PublishSetReviewToStore;
use App\Actions\PublishToStore;
use App\Filament\Resources\SetReviews\Pages\EditSetReview;
use App\Models\CurrencyPair;
use App\Models\Ea;
use App\Models\ProductPage;
use App\Models\SetReview;
use App\Models\User;
use App\Support\DraftImages;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DraftImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't', 'checkout.enabled' => false]);
        Http::fake(['*' => Http::response(['data' => ['id' => 1]])]);
    }

    private function media(Ea $ea, string $name, string $collection)
    {
        return $ea->addMedia(UploadedFile::fake()->image($name))->toMediaCollection($collection);
    }

    public function test_mistyped_picture_is_corrected_and_the_gallery_skips_pictures_in_the_text(): void
    {
        $ea = Ea::factory()->create(['supported_pairs' => null]);
        $ea->currencyPairs()->attach(CurrencyPair::firstOrCreate(['slug' => 'btcusd'], ['symbol' => 'BTCUSD', 'is_active' => true]));
        $in = $this->media($ea, 'in.png', 'other_result_images');
        $out = $this->media($ea, 'out.png', 'live_signal_images');
        $typo = str_replace('.png', 'C.png', $in->getUrl());
        ProductPage::create(['ea_id' => $ea->id, 'intro' => "A\n\n![shot]($typo)\n\n![other](https://x.test/a.png)"]);

        app(PublishToStore::class)->run($ea->fresh(), ['price_cents' => 1, 'sale_price_cents' => 1]);

        Http::assertSent(fn ($r) => $r['extended']['description_md'] === "A\n\n![shot]({$in->getUrl()})\n\n![other](https://x.test/a.png)"
            && array_column($r['extended']['images'], 'url') === [Ea::storeUrl($out->fresh())]
            && $r['market'] === 'BTCUSD' && ! isset($r['hue']));
    }

    public function test_fresh_ai_text_keeps_only_real_pictures(): void
    {
        $ea = Ea::factory()->create();
        $m = $this->media($ea, 'a.png', 'other_result_images');
        $typo = str_replace('.png', 'x.png', $m->getUrl());

        $this->assertSame(['intro' => "![a]({$m->getUrl()}) [link](https://x.test) ", 'n' => 3],
            DraftImages::onlyFrom(['intro' => "![a]($typo) [link](https://x.test) ![made up](https://x.test/b.png)", 'n' => 3], $ea->media()->get()));
    }

    public function test_a_sent_set_review_is_marked_sent_until_it_is_edited(): void
    {
        $r = SetReview::create(['ea_id' => Ea::factory()->create()->id, 'status' => 'sent']);
        $r->update(['final_verdict' => 'New']);
        $this->assertSame('generated', $r->fresh()->status);
    }

    public function test_set_screenshots_are_sent_in_the_gallery_only(): void
    {
        $ea = Ea::factory()->create();
        $m = $this->media($ea, 'set.png', 'set_file_images');
        $img = "![inputs]({$m->getUrl()})";
        SetReview::create(['ea_id' => $ea->id, 'seo_introduction' => "Intro\n\n![mine](https://x.test/storage/999/a.png)",
            'load_set_steps' => ['mt5' => "1. Open\n\n$img\n\n2. Load"]])
            ->setFiles()->create(['name' => 'a.set', 'sort_order' => 1]);

        app(PublishSetReviewToStore::class)->run($ea->fresh());

        Http::assertSent(fn ($r) => $r['content']['load_set_steps'][0]['steps'] === "1. Open\n\n2. Load"
            && str_contains($r['content']['seo_introduction'], '/storage/999/')
            && array_column($r['content']['images'], 'url') === [Ea::storeUrl($m->fresh())]);
    }

    public function test_a_generated_set_review_can_be_edited_and_saved(): void
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create();
        $u->assignRole('editor');
        $this->actingAs($u);
        $r = SetReview::create(['ea_id' => Ea::factory()->create()->id, 'specs_table' => "| A | B |\n|---|---|", 'who_should_use' => ['one', 'two']]);

        Livewire::test(EditSetReview::class, ['record' => $r->id])->fillForm(['vendor_docs' => 'Lots=0.1'])->call('save')->assertHasNoFormErrors();
        $r->refresh();
        $this->assertSame(["| A | B |\n|---|---|", ['one', 'two'], 'Lots=0.1'], [$r->specs_table, $r->who_should_use, $r->vendor_docs]);

        Livewire::test(EditSetReview::class, ['record' => $r->id])->fillForm(['specs_table' => '[broken'])->call('save')->assertHasFormErrors(['specs_table']);
    }
}
