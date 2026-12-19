<?php

namespace App\Services;

use App\Models\PrintSetting;
use Illuminate\Support\Facades\DB;

class PrintSettingService
{
    public function __construct(
        protected AuditLogService $auditLog,
    ) {}

    /**
     * Create a new printer mapping.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $actorId): PrintSetting
    {
        return DB::transaction(function () use ($data, $actorId): PrintSetting {
            $isDefault = (bool) ($data['is_default'] ?? true);

            if ($isDefault) {
                PrintSetting::query()
                    ->where('document_type', $data['document_type'])
                    ->where('station', $data['station'])
                    ->update(['is_default' => false]);
            }

            $setting = PrintSetting::create([
                'printer_name' => $data['printer_name'],
                'document_type' => $data['document_type'],
                'document_label' => $data['document_label'],
                'paper_size' => $data['paper_size'],
                'orientation' => $data['orientation'],
                'station' => $data['station'],
                'status' => $data['status'] ?? 'connected',
                'is_default' => $isDefault,
                'is_active' => true,
            ]);

            $this->auditLog->log(
                action: 'print_setting.created',
                tableName: 'print_settings',
                recordId: $setting->id,
                oldValues: null,
                newValues: $setting->toArray(),
                userId: $actorId,
            );

            return $setting;
        });
    }

    /**
     * Update an existing printer mapping.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PrintSetting $setting, array $data, int $actorId): PrintSetting
    {
        return DB::transaction(function () use ($setting, $data, $actorId): PrintSetting {
            $oldValues = $setting->toArray();
            $isDefault = (bool) ($data['is_default'] ?? $setting->is_default);

            if ($isDefault) {
                PrintSetting::query()
                    ->where('id', '!=', $setting->id)
                    ->where('document_type', $data['document_type'])
                    ->where('station', $data['station'])
                    ->update(['is_default' => false]);
            }

            $setting->update([
                'printer_name' => $data['printer_name'],
                'document_type' => $data['document_type'],
                'document_label' => $data['document_label'],
                'paper_size' => $data['paper_size'],
                'orientation' => $data['orientation'],
                'station' => $data['station'],
                'status' => $data['status'] ?? $setting->status,
                'is_default' => $isDefault,
            ]);

            $this->auditLog->log(
                action: 'print_setting.updated',
                tableName: 'print_settings',
                recordId: $setting->id,
                oldValues: $oldValues,
                newValues: $setting->toArray(),
                userId: $actorId,
            );

            return $setting;
        });
    }

    /**
     * Toggle active status of a printer mapping.
     */
    public function toggleActive(PrintSetting $setting, int $actorId): PrintSetting
    {
        return DB::transaction(function () use ($setting, $actorId): PrintSetting {
            $oldActive = $setting->is_active;
            $setting->update(['is_active' => ! $oldActive]);

            $this->auditLog->log(
                action: $setting->is_active ? 'print_setting.activated' : 'print_setting.deactivated',
                tableName: 'print_settings',
                recordId: $setting->id,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => $setting->is_active],
                userId: $actorId,
            );

            return $setting;
        });
    }
}
