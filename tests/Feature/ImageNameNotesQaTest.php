<?php

namespace Tests\Feature;

use App\Actions\GenerateEaContent;
use App\Models\Ea;
use App\Models\PromptTemplate;
use App\Services\DeepSeekClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImageNameNotesQaTest extends TestCase
{
    use RefreshDatabase;

    private function prompt(Ea $ea, string $body): string
    {
        PromptTemplate::create(['type' => 'product_page', 'name' => 'default', 'body' => $body, 'is_active' => true]);
        $box = new \stdClass;
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()
            ->andReturnUsing(function ($p) use ($box) {
                $box->p = $p;

                return '{"short_description":"x"}';
            });
        app(GenerateEaContent::class)->run($ea, 'product_page');

        return $box->p;
    }

    public function test_hostile_names_all_collections(): void
    {
        $ea = Ea::factory()->create(['name' => 'QA EA', 'vendor_description' => 'v {{ea_specs}} {{ea_name}}', 'review_notes' => 'r {{ea_name}}']);
        $names = [
            'live_signal_images' => ['  Padded name  ', '|||', "tab\there\r\nline", 'Ünï ✓ 日本語', '{{ea_name}} x', '   '],
            'myfxbook_review_images' => ['MFX named'],
            'other_result_images' => ['Other | named'],
        ];
        $i = 0;
        foreach ($names as $col => $list) {
            foreach ($list as $n) {
                $ea->addMedia(UploadedFile::fake()->image('f'.(++$i).'.png'))->usingName($n)->toMediaCollection($col);
            }
        }
        $ea->addMedia(UploadedFile::fake()->image('same.png'))->toMediaCollection('live_signal_images'); // name == base
        $ea->addMedia(UploadedFile::fake()->image('set1.png'))->usingName('Set shot')->toMediaCollection('set_file_images');

        $p = $this->prompt($ea, "I[{{supplied_images}}]\nS[{{set_file_screenshots}}]\nV[{{supplied_contents}}]\nR[{{review_notes}}]\nN[{{ea_name}}]");

        $lines = array_values(array_filter(explode("\n", substr($p, 2, strpos($p, "]\nS[") - 2))));
        $this->assertCount(9, $lines);
        foreach ($lines as $l) {
            $this->assertMatchesRegularExpression('#^\S+ \| type: (live_signal|myfxbook_review|other_result) \| note: [^|\r\n\t]*$#', $l);
        }
        $this->assertStringEndsWith('| note: Padded name', $lines[0]);
        $this->assertStringEndsWith('| note: ', $lines[1]);
        $this->assertStringEndsWith('| note: tab here line', $lines[2]);
        $this->assertStringEndsWith('| note: Ünï ✓ 日本語', $lines[3]);
        $this->assertStringEndsWith('| note: {{ea_name}} x', $lines[4]);
        $this->assertStringEndsWith('| note: ', $lines[5]);
        $this->assertStringEndsWith('| type: live_signal | note: ', $lines[6]);
        $this->assertStringEndsWith('| type: myfxbook_review | note: MFX named', $lines[7]);
        $this->assertStringEndsWith('| type: other_result | note: Other named', $lines[8]);
        $this->assertMatchesRegularExpression('#S\[\S+\]\n#', $p); // bare URL only
        $this->assertStringContainsString('v {{ea_specs}} {{ea_name}}', $p);
        $this->assertStringContainsString('r {{ea_name}}', $p);
        $this->assertStringContainsString('N[QA EA]', $p);
    }

    public function test_real_upload_style_hashed_file_name_keeps_original_name_as_note(): void
    {
        $ea = Ea::factory()->create(['vendor_description' => 'x']);
        $ea->addMedia(UploadedFile::fake()->image('IMG_1234.png'))->usingFileName('hash9f8e7d.png')->toMediaCollection('live_signal_images');
        $p = $this->prompt($ea, 'I[{{supplied_images}}]');
        $this->assertStringContainsString('| note: IMG_1234]', $p);
    }
}
