<?php

namespace App\Console\Commands;

use App\Services\Marketplace\ShippingLabelService;
use Illuminate\Console\Command;

class CleanupMarketplaceLabelsCommand extends Command
{
    protected $signature = 'marketplace:cleanup-labels {--days= : Override retention days}';

    protected $description = 'Hapus cache label pengiriman PDF marketplace yang melewati masa retensi.';

    public function handle(ShippingLabelService $labelService): int
    {
        $days = $this->option('days') !== null ? (int) $this->option('days') : null;
        $deleted = $labelService->cleanupExpiredLabels($days);

        $this->info("Berhasil menghapus {$deleted} file label PDF kedaluwarsa.");

        return self::SUCCESS;
    }
}
