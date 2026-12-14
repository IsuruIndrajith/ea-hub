<?php

namespace Tests\Feature;

use App\Actions\GenerateEaContent;
use App\Filament\Resources\Eas\Pages\EditEa;
use App\Filament\Resources\Eas\Pages\ViewEa;
use App\Models\Ea;
use App\Models\GeneratedContent;
use App\Models\ProductPage;
use App\Models\PromptTemplate;
use App\Models\SetFile;
use App\Models\SetParameter;
use App\Models\SetReview;
use App\Models\User;
use App\Services\DeepSeekClient;
use Database\Seeders\RoleSeeder;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Independent QA probes for 2026-12-generator-real-inputs. Seeded data in every test; DeepSeek mocked. */
class GeneratorRealInputsQaTest extends TestCase
{
    use RefreshDatabase;

    private function tpl(string $type, string $body): void
    {
        PromptTemplate::create(['type' => $type, 'name' => 'd', 'body' => $body, 'is_active' => true]);
    }

    private function capture(string $resp = '{"short_description":"x"}'): object
    {
        $b = new \stdClass;
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()->andReturnUsing(function ($p) use ($b, $resp) {
            $b->prompt = $p;

            return $resp;
        });

        return $b;
    }

    private function noCall(): void
    {
        $this->mock(DeepSeekClient::class)->shouldNotReceive('chat');
    }

    public function test_all_placeholders_regression_and_images_names(): void
    {
        $this->tpl('set_review', 'EA[{{ea_name}}] PK[{{primary_keywords}}] SK[{{secondary_keywords}}] VU[{{vendor_url}}] DN[{{developer_name}}] DP[{{developer_profile_link}}] DB[{{developer_background}}] PL[{{platform}}] PU[{{product_page_url}}] MX[{{myfxbook_signals}}] MQ[{{mql5_signals}}] SS[{{set_file_screenshots}}] VD[{{vendor_docs}}] CN[{{config_notes}}] NM[{{set_file_names}}] SD[{{set_file_data}}]');
        $ea = Ea::factory()->create(['name' => 'QA EA', 'primary_keywords' => ['k1', 'k2'], 'secondary_keywords' => ['s1'], 'developer_name' => 'Dev D', 'developer_profile_link' => 'https://d.test/p', 'developer_background' => 'BG', 'platform' => 'MT5', 'product_page_url' => 'https://p.test/x', 'vendor_url' => 'https://v.test/x']);
        $ea->signals()->create(['type' => 'myfxbook', 'url' => 'https://mfx.test/1', 'notes' => 'n1']);
        $ea->signals()->create(['type' => 'mql5', 'url' => 'https://mql.test/1']);
        $ea->addMedia(UploadedFile::fake()->image('NoExt'))->usingFileName('abc123.png')->toMediaCollection('set_file_images');
        $ea->addMedia(UploadedFile::fake()->image('Gold.set.png'))->toMediaCollection('set_file_images');
        $ea->addMedia(UploadedFile::fake()->image('B.set.png'))->toMediaCollection('set_file_images');
        $r = SetReview::create(['ea_id' => $ea->id, 'vendor_docs' => 'VDOCS', 'config_notes' => 'CNOTES']);
        $f = SetFile::create(['set_review_id' => $r->id, 'name' => 'A.set', 'purpose' => 'PURP', 'risk_params' => ['risk' => 1]]);
        SetParameter::create(['set_file_id' => $f->id, 'name' => 'Lots', 'value' => '0.5', 'group' => 'G1']);
        $b = $this->capture('{"content":{}}');
        app(GenerateEaContent::class)->run($ea, 'set_review');
        fwrite(STDERR, "\nPROMPT: ".$b->prompt."\n");
        foreach (['EA[QA EA]', 'PK[k1, k2]', 'SK[s1]', 'VU[https://v.test/x]', 'DN[Dev D]', 'DP[https://d.test/p]', 'DB[BG]', 'PL[MT5]', 'PU[https://p.test/x]', 'MX[URL: https://mfx.test/1 | Notes: n1]', 'MQ[URL: https://mql.test/1]', 'VD[VDOCS]', 'CN[CNOTES]', 'SET file: A.set', 'Purpose: PURP', 'Lots = 0.5', 'Risk params: {"risk":1}'] as $s) {
            $this->assertStringContainsString($s, $b->prompt, $s);
        }
        $this->assertStringNotContainsString('{{', $b->prompt);
        $this->assertStringContainsString('Gold.set.png', $b->prompt);
        $this->assertStringContainsString('B.set.png', $b->prompt);
        $this->assertStringNotContainsString('abc123', explode('NM[', $b->prompt)[1]);
        $this->assertStringContainsString('SS[http', $b->prompt);
    }

    public function test_image_lines_exact_and_multiple(): void
    {
        $this->tpl('product_page', '{{supplied_images}}');
        $ea = Ea::factory()->create(['vendor_description' => 'd']);
        $ea->addMedia(UploadedFile::fake()->image('a.png'))->toMediaCollection('live_signal_images');
        $ea->addMedia(UploadedFile::fake()->image('b.png'))->toMediaCollection('live_signal_images');
        $b = $this->capture();
        app(GenerateEaContent::class)->run($ea, 'product_page');
        $lines = explode("\n", $b->prompt);
        $this->assertCount(2, $lines);
        foreach ($lines as $l) {
            $this->assertMatchesRegularExpression('#^\S+ \| type: live_signal \| note: $#', $l);
        }
    }

    public function test_no_images_no_specs_yield_empty(): void
    {
        $this->tpl('product_page', 'I[{{supplied_images}}]S[{{ea_specs}}]R[{{review_notes}}]D[{{set_file_data}}]');
        $ea = Ea::factory()->create(['vendor_description' => 'd', 'supported_pairs' => [], 'recommended_timeframe' => null, 'strategy_type' => null, 'account_type' => null, 'min_deposit' => null, 'recommended_deposit' => null, 'recommended_leverage' => null, 'vps_requirement' => null, 'version' => null]);
        $b = $this->capture();
        app(GenerateEaContent::class)->run($ea, 'product_page');
        $this->assertSame('I[]S[]R[]D[]', $b->prompt);
    }

    public function test_all_spec_labels(): void
    {
        $this->tpl('product_page', '{{ea_specs}}');
        $ea = Ea::factory()->create(['vendor_description' => 'd', 'supported_pairs' => ['A', 'B'], 'recommended_timeframe' => 'H1', 'strategy_type' => 'Grid', 'account_type' => 'ECN', 'min_deposit' => '100', 'recommended_deposit' => '500', 'recommended_leverage' => '1:500', 'vps_requirement' => 'Yes', 'version' => '2.0']);
        $b = $this->capture();
        app(GenerateEaContent::class)->run($ea, 'product_page');
        fwrite(STDERR, "\nSPECS: ".$b->prompt."\n");
        $this->assertSame("Supported pairs: A, B\nRecommended timeframe: H1\nStrategy type: Grid\nAccount type: ECN\nMinimum deposit: 100\nRecommended deposit: 500\nRecommended leverage: 1:500\nVPS requirement: Yes\nVersion: 2.0", $b->prompt);
    }

    public function test_whitespace_only_counts_as_empty_both_guards(): void
    {
        $this->tpl('product_page', 'x');
        $this->tpl('set_review', 'x');
        $ea = Ea::factory()->create(['vendor_description' => "  \n\t "]);
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent']);
        SetReview::create(['ea_id' => $ea->id, 'vendor_docs' => '   ', 'config_notes' => "\n"]);
        $this->noCall();
        foreach (['product_page' => 'Paste the vendor description first', 'set_review' => 'Add SET file contents to Vendor docs or Config notes before generating'] as $t => $m) {
            try {
                app(GenerateEaContent::class)->run($ea, $t);
                $this->fail("no throw $t");
            } catch (RuntimeException $e) {
                $this->assertSame($m, $e->getMessage());
            }
        }
        $this->assertSame('sent', $page->fresh()->status);
        $this->assertSame(0, GeneratedContent::count());
    }

    public function test_setfile_row_with_only_name_passes_guard_probe(): void
    {
        // Probe: SetFile with a name only (no values/params) - does the guard treat it as "SET data"?
        $this->tpl('set_review', 'D[{{set_file_data}}]');
        $ea = Ea::factory()->create();
        $r = SetReview::create(['ea_id' => $ea->id]);
        SetFile::create(['set_review_id' => $r->id, 'name' => 'Empty.set']);
        $b = $this->capture('{"content":{}}');
        app(GenerateEaContent::class)->run($ea, 'set_review');
        fwrite(STDERR, "\nNAME-ONLY SETFILE passed guard; data=".$b->prompt."\n");
        $this->assertTrue(true);
    }

    public function test_set_review_guard_passes_with_setfile_data_only(): void
    {
        $this->tpl('set_review', 'D[{{set_file_data}}]');
        $ea = Ea::factory()->create();
        $r = SetReview::create(['ea_id' => $ea->id]);
        SetFile::create(['set_review_id' => $r->id, 'name' => 'A.set', 'values' => ['Lots' => '1']]);
        $b = $this->capture('{"content":{}}');
        app(GenerateEaContent::class)->run($ea, 'set_review');
        $this->assertStringContainsString('Lots', $b->prompt);
    }

    public function test_error_fenced_and_set_review_unchanged(): void
    {
        $this->tpl('set_review', 'x');
        $this->tpl('product_page', 'x');
        $ea = Ea::factory()->create(['vendor_description' => 'd']);
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent', 'intro' => 'KEEP']);
        $r = SetReview::create(['ea_id' => $ea->id, 'vendor_docs' => 'v', 'status' => 'sent', 'seo_introduction' => 'KEEPSR']);
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->twice()->andReturn("```json\n{\"error\":\"insufficient_input\"}\n```");
        foreach (['product_page', 'set_review'] as $t) {
            try {
                app(GenerateEaContent::class)->run($ea, $t);
                $this->fail('no throw');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('insufficient_input', $e->getMessage());
            }
        }
        $this->assertSame('sent', $page->fresh()->status);
        $this->assertSame('KEEP', $page->fresh()->intro);
        $this->assertSame('sent', $r->fresh()->status);
        $this->assertSame('KEEPSR', $r->fresh()->seo_introduction);
        $this->assertSame(0, GeneratedContent::count());
    }

    public function test_filament_action_shows_danger_notification_on_edit_and_view(): void
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('admin');
        $this->actingAs($u);
        $this->tpl('product_page', 'x');
        $ea = Ea::factory()->create(['vendor_description' => null]);
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent']);
        $this->noCall();
        foreach ([EditEa::class, ViewEa::class] as $p) {
            Livewire::test($p, ['record' => $ea->getRouteKey()])
                ->callAction('generate_content', ['type' => 'product_page'])
                ->assertNotified(Notification::make()->title('Generation failed')->body('Paste the vendor description first')->danger());
        }
        $this->assertSame('sent', $page->fresh()->status);
    }

    public function test_form_labels_helper_and_infolist(): void
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('admin');
        $this->actingAs($u);
        $ea = Ea::factory()->create(['vendor_description' => 'VDESC-XYZ', 'review_notes' => 'RN-XYZ']);
        Livewire::test(EditEa::class, ['record' => $ea->getRouteKey()])
            ->assertSee('Vendor description (paste from vendor page)')
            ->assertSee('Top10EA review notes: own backtest/demo observations, verdict');
        Livewire::test(ViewEa::class, ['record' => $ea->getRouteKey()])->assertSee('VDESC-XYZ')->assertSee('RN-XYZ');
        $this->assertStringContainsString('Paste the .set file text', file_get_contents(app_path('Filament/Resources/SetReviews/Schemas/SetReviewForm.php')));
    }
}
