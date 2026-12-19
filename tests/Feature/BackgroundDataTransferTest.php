<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Jobs\ExportFinancialReportJob;
use App\Jobs\ExportSalesJob;
use App\Jobs\ProcessReconciliationImportJob;
use App\Models\DataTransfer;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackgroundDataTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_upload_dispatches_job_and_stores_private_file(): void
    {
        Queue::fake();
        Storage::fake('local');

        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $file = UploadedFile::fake()->createWithContent('reconcile.csv', "no_pesanan,nominal_pencairan\nORD-1,100000\n");

        $response = $this->actingAs($admin)->postJson(route('admin.reconciliation.upload'), [
            'platform' => 'shopee',
            'file' => $file,
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure(['data_transfer_id', 'status']);

        $transfer = DataTransfer::query()->findOrFail($response->json('data_transfer_id'));
        $this->assertSame(DataTransfer::TYPE_RECONCILIATION_IMPORT, $transfer->type);
        $this->assertSame(DataTransfer::STATUS_PENDING, $transfer->status);
        $this->assertStringStartsWith('imports/', (string) $transfer->file_path);
        Storage::disk('local')->assertExists($transfer->file_path);

        Queue::assertPushed(ProcessReconciliationImportJob::class, function ($job) use ($transfer) {
            return $job->dataTransferId === $transfer->id;
        });
    }

    public function test_sales_export_dispatches_job_and_executes_successfully(): void
    {
        Queue::fake();
        Storage::fake('local');

        $admin = User::factory()->create(['role' => Role::Admin->value]);

        $response = $this->actingAs($admin)->getJson(route('sales.export'));
        $response->assertStatus(202)
            ->assertJsonStructure(['data_transfer_id', 'status']);

        $transferId = $response->json('data_transfer_id');
        Queue::assertPushed(ExportSalesJob::class, fn ($job) => $job->dataTransferId === $transferId);

        // Execute job synchronously
        (new ExportSalesJob($transferId, []))->handle();

        $transfer = DataTransfer::query()->findOrFail($transferId);
        $this->assertSame(DataTransfer::STATUS_COMPLETED, $transfer->status);
        $this->assertStringStartsWith('exports/', (string) $transfer->file_path);
        Storage::disk('local')->assertExists($transfer->file_path);
    }

    public function test_financial_report_export_dispatches_job(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => Role::Admin->value]);

        $response = $this->actingAs($admin)->getJson('/laporan/keuangan/ekspor?format=csv');
        $response->assertStatus(202)
            ->assertJsonStructure(['data_transfer_id', 'status']);

        $transferId = $response->json('data_transfer_id');
        Queue::assertPushed(ExportFinancialReportJob::class, fn ($job) => $job->dataTransferId === $transferId);
    }

    public function test_download_authorization_allows_owner_and_admin_but_forbids_other_users(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['role' => Role::Cs->value]);
        $otherCs = User::factory()->create(['role' => Role::Cs->value]);
        $admin = User::factory()->create(['role' => Role::Admin->value]);

        Storage::disk('local')->put('exports/test_export.csv', "col1,col2\n1,2\n");

        $transfer = DataTransfer::query()->create([
            'user_id' => $owner->id,
            'type' => DataTransfer::TYPE_SALES_EXPORT,
            'status' => DataTransfer::STATUS_COMPLETED,
            'file_path' => 'exports/test_export.csv',
            'meta' => ['filename' => 'test_export.csv'],
            'completed_at' => now(),
        ]);

        $this->actingAs($otherCs)
            ->get(route('data-transfers.download', $transfer->id))
            ->assertStatus(403);

        $this->actingAs($owner)
            ->get(route('data-transfers.download', $transfer->id))
            ->assertStatus(200);

        $this->actingAs($admin)
            ->get(route('data-transfers.download', $transfer->id))
            ->assertStatus(200);
    }
}
