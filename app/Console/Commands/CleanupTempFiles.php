<?php

namespace App\Console\Commands;

use App\Models\DataTransfer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupTempFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:cleanup-temp-files';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hapus file sementara impor (>7 hari) & ekspor (>3 hari) serta bersihkan record transfer yang filenya sudah terhapus';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $disk = Storage::disk('local');

        $deletedImports = $this->cleanupDirectory($disk, 'imports', now()->subDays(7)->getTimestamp());
        $deletedExports = $this->cleanupDirectory($disk, 'exports', now()->subDays(3)->getTimestamp());

        $cleanedRecords = 0;
        DataTransfer::query()
            ->whereNotNull('file_path')
            ->whereIn('status', [DataTransfer::STATUS_COMPLETED, DataTransfer::STATUS_FAILED])
            ->chunkById(100, function ($transfers) use ($disk, &$cleanedRecords): void {
                foreach ($transfers as $transfer) {
                    if (! $disk->exists($transfer->file_path)) {
                        $transfer->delete();
                        $cleanedRecords++;
                    }
                }
            });

        $this->info("Pembersihan selesai: {$deletedImports} file impor, {$deletedExports} file ekspor, dan {$cleanedRecords} record transfer dihapus.");

        return self::SUCCESS;
    }

    /**
     * Hapus file dalam direktori disk lokal yang lebih tua dari cutoff timestamp.
     */
    private function cleanupDirectory($disk, string $directory, int $cutoffTimestamp): int
    {
        if (! $disk->exists($directory)) {
            return 0;
        }

        $deleted = 0;
        foreach ($disk->allFiles($directory) as $file) {
            if ($disk->lastModified($file) < $cutoffTimestamp) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}
