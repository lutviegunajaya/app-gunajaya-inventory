<?php

namespace Tests\Feature;

use App\Models\DataTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CleanupTempFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_deletes_old_files_and_keeps_recent_files(): void
    {
        Storage::fake('local');

        $disk = Storage::disk('local');

        // File lama (> 7 hari untuk imports, > 3 hari untuk exports)
        $disk->put('imports/old_import.csv', 'old');
        $disk->put('exports/old_export.xlsx', 'old');

        // File baru (masih dalam batas retensi)
        $disk->put('imports/new_import.csv', 'new');
        $disk->put('exports/new_export.xlsx', 'new');

        // Set mtime file lama menggunakan touch() pada path asli fake disk
        touch($disk->path('imports/old_import.csv'), now()->subDays(8)->getTimestamp());
        touch($disk->path('exports/old_export.xlsx'), now()->subDays(4)->getTimestamp());

        $user = User::factory()->create();

        $orphanTransfer = DataTransfer::create([
            'user_id' => $user->id,
            'type' => DataTransfer::TYPE_SALES_EXPORT,
            'status' => DataTransfer::STATUS_COMPLETED,
            'file_path' => 'exports/old_export.xlsx',
        ]);

        $activeTransfer = DataTransfer::create([
            'user_id' => $user->id,
            'type' => DataTransfer::TYPE_SALES_EXPORT,
            'status' => DataTransfer::STATUS_COMPLETED,
            'file_path' => 'exports/new_export.xlsx',
        ]);

        $this->artisan('app:cleanup-temp-files')
            ->assertExitCode(0);

        $disk->assertMissing('imports/old_import.csv');
        $disk->assertMissing('exports/old_export.xlsx');
        $disk->assertExists('imports/new_import.csv');
        $disk->assertExists('exports/new_export.xlsx');

        $this->assertDatabaseMissing('data_transfers', ['id' => $orphanTransfer->id]);
        $this->assertDatabaseHas('data_transfers', ['id' => $activeTransfer->id]);
    }
}
