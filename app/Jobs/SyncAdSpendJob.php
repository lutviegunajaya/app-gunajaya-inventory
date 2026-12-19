<?php

namespace App\Jobs;

use App\Services\AdSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncAdSpendJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $storeId,
        public string $adDate,
    ) {
        $this->onQueue('default');
    }

    public function handle(AdSyncService $adSyncService): void
    {
        $adSyncService->syncToOrders($this->storeId, $this->adDate);
    }
}
