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
}
