<?php

namespace App\Jobs;

use App\Actions\PublishToStore;
use App\Models\Ea;
use App\Models\ProductPage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncProductToStore implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 30;

    public function __construct(
        private readonly int $eaId,
        private readonly int $productPageId,
        private readonly array $overrides,
    ) {}

    public function handle(PublishToStore $action): void
    {
        $ea = Ea::findOrFail($this->eaId);
        $action->run($ea, $this->overrides);
        ProductPage::findOrFail($this->productPageId)->update(['status' => 'published']);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('SyncProductToStore failed after retries', [
            'ea_id'           => $this->eaId,
            'product_page_id' => $this->productPageId,
            'error'           => $e->getMessage(),
        ]);
        // Reset so the admin can re-attempt from the UI.
        ProductPage::find($this->productPageId)?->update(['status' => 'in_review']);
    }
}
