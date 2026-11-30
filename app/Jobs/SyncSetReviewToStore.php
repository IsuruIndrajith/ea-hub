<?php

namespace App\Jobs;

use App\Actions\PublishSetReviewToStore;
use App\Models\Ea;
use App\Models\SetReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncSetReviewToStore implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 30;

    public function __construct(
        private readonly int $eaId,
        private readonly int $setReviewId,
        private readonly bool $isPublished,
    ) {}

    public function handle(PublishSetReviewToStore $action): void
    {
        $ea = Ea::findOrFail($this->eaId);
        $action->run($ea, $this->isPublished);
        SetReview::findOrFail($this->setReviewId)->update([
            'status' => $this->isPublished ? 'published' : 'draft',
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('SyncSetReviewToStore failed after retries', [
            'ea_id'         => $this->eaId,
            'set_review_id' => $this->setReviewId,
            'is_published'  => $this->isPublished,
            'error'         => $e->getMessage(),
        ]);
        // Reset so the admin can re-attempt from the UI.
        SetReview::find($this->setReviewId)?->update(['status' => 'in_review']);
    }
}
