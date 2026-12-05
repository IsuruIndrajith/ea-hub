<?php

namespace Tests\Feature;

use App\Models\Ea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaWebConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_url_is_the_resized_conversion_when_generated_else_original(): void
    {
        Storage::fake('public');
        $ea = Ea::factory()->create();

        $big = $ea->addMedia(UploadedFile::fake()->image('big.png', 2400, 1200))
            ->preservingOriginal()->toMediaCollection('live_signal_images');

        $this->assertTrue($big->hasGeneratedConversion('web'));
        $this->assertStringContainsString('big-web.', Ea::storeUrl($big));
        [$w] = getimagesize(Storage::disk('public')->path($big->getPathRelativeToRoot('web')));
        $this->assertSame(1600, $w);

        // a file that cannot be converted falls back to the original
        $txt = $ea->addMedia(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->toMediaCollection('other_result_images');
        $this->assertFalse($txt->hasGeneratedConversion('web'));
        $this->assertSame($txt->getUrl(), Ea::storeUrl($txt));
    }

    public function test_small_image_is_not_upsized_and_keeps_its_format(): void
    {
        Storage::fake('public');
        $m = Ea::factory()->create()->addMedia(UploadedFile::fake()->image('small.png', 800, 400))->toMediaCollection('live_signal_images');

        $path = Storage::disk('public')->path($m->getPathRelativeToRoot('web'));
        $this->assertStringEndsWith('.png', $path);
        $info = getimagesize($path);
        $this->assertSame(800, $info[0]);
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
    }

    public function test_only_width_is_capped_tall_images_keep_their_height(): void
    {
        ini_set('memory_limit', '1G'); // GD needs ~60MB per 2400x6000 bitmap
        Storage::fake('public');
        $ea = Ea::factory()->create();
        $web = function (int $w, int $h) use ($ea) {
            $m = $ea->addMedia(UploadedFile::fake()->image("t{$w}.png", $w, $h))->toMediaCollection('live_signal_images');
            $info = getimagesize(Storage::disk('public')->path($m->getPathRelativeToRoot('web')));

            return [$info[0], $info[1], $info[2]];
        };

        $this->assertSame([1200, 3000, IMAGETYPE_PNG], $web(1200, 3000));
        $this->assertSame([1600, 4000, IMAGETYPE_PNG], $web(2400, 6000));
    }
}
