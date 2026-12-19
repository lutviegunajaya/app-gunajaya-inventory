<?php

namespace App\Services;

use App\Models\Courier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourierService
{
    public function __construct(
        protected AuditLogService $auditLog,
    ) {}

    /**
     * Create a new courier with globally unique aliases.
     *
     * @param  array<string, mixed>  $data
     */
    public function createCourier(array $data, int $actorId): Courier
    {
        return DB::transaction(function () use ($data, $actorId): Courier {
            $aliases = $this->normalizeAliases($data['aliases'] ?? []);
            $this->assertAliasesUnique($data['official_name'], $aliases);

            $courier = Courier::create([
                'official_name' => trim($data['official_name']),
                'aliases' => $aliases,
                'pickup_sessions' => $data['pickup_sessions'] ?? [],
                'ready_before_minutes' => (int) ($data['ready_before_minutes'] ?? 60),
                'is_active' => true,
            ]);

            $this->auditLog->log(
                action: 'courier.created',
                tableName: 'couriers',
                recordId: $courier->id,
                oldValues: null,
                newValues: $courier->only([
                    'official_name', 'aliases', 'pickup_sessions', 'ready_before_minutes', 'is_active',
                ]),
                userId: $actorId,
            );

            return $courier;
        });
    }

    /**
     * Update an existing courier and its aliases.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateCourier(Courier $courier, array $data, int $actorId): Courier
    {
        return DB::transaction(function () use ($courier, $data, $actorId): Courier {
            $oldValues = $courier->only([
                'official_name', 'aliases', 'pickup_sessions', 'ready_before_minutes', 'is_active',
            ]);

            $aliases = $this->normalizeAliases($data['aliases'] ?? []);
            $this->assertAliasesUnique($data['official_name'], $aliases, $courier->id);

            $courier->update([
                'official_name' => trim($data['official_name']),
                'aliases' => $aliases,
                'pickup_sessions' => $data['pickup_sessions'] ?? [],
                'ready_before_minutes' => (int) ($data['ready_before_minutes'] ?? 60),
            ]);

            $this->auditLog->log(
                action: 'courier.updated',
                tableName: 'couriers',
                recordId: $courier->id,
                oldValues: $oldValues,
                newValues: $courier->only([
                    'official_name', 'aliases', 'pickup_sessions', 'ready_before_minutes', 'is_active',
                ]),
                userId: $actorId,
            );

            return $courier;
        });
    }

    /**
     * Soft deactivate or activate a courier.
     */
    public function toggleActive(Courier $courier, int $actorId): Courier
    {
        return DB::transaction(function () use ($courier, $actorId): Courier {
            $oldActive = $courier->is_active;
            $courier->update(['is_active' => ! $oldActive]);

            $this->auditLog->log(
                action: $courier->is_active ? 'courier.activated' : 'courier.deactivated',
                tableName: 'couriers',
                recordId: $courier->id,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => $courier->is_active],
                userId: $actorId,
            );

            return $courier;
        });
    }

    /**
     * Resolve a courier from CSV/manual input using case-insensitive official_name or aliases.
     */
    public function resolveCourierByName(string $input): ?Courier
    {
        $needle = mb_strtolower(trim($input));
        if ($needle === '') {
            return null;
        }

        $couriers = Courier::query()->where('is_active', true)->get();

        foreach ($couriers as $courier) {
            if (mb_strtolower($courier->official_name) === $needle) {
                return $courier;
            }

            foreach ($courier->aliases ?? [] as $alias) {
                if (mb_strtolower((string) $alias) === $needle) {
                    return $courier;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $aliases
     * @return list<string>
     */
    protected function normalizeAliases(array $aliases): array
    {
        $seen = [];
        $result = [];

        foreach ($aliases as $alias) {
            $trimmed = trim((string) $alias);
            if ($trimmed === '') {
                continue;
            }

            $lower = mb_strtolower($trimmed);
            if (isset($seen[$lower])) {
                continue;
            }

            $seen[$lower] = true;
            $result[] = $trimmed;
        }

        return $result;
    }

    /**
     * Ensure official_name and all aliases are unique across all couriers (case-insensitive).
     *
     * @param  list<string>  $aliases
     */
    protected function assertAliasesUnique(string $officialName, array $aliases, ?int $ignoreCourierId = null): void
    {
        $others = Courier::query()
            ->when($ignoreCourierId !== null, fn ($q) => $q->where('id', '!=', $ignoreCourierId))
            ->get();

        $existingTokens = [];
        foreach ($others as $other) {
            $existingTokens[mb_strtolower($other->official_name)] = $other->official_name;
            foreach ($other->aliases ?? [] as $alias) {
                $existingTokens[mb_strtolower((string) $alias)] = $other->official_name;
            }
        }

        if (isset($existingTokens[mb_strtolower(trim($officialName))])) {
            throw ValidationException::withMessages([
                'official_name' => "Nama resmi \"{$officialName}\" sudah dipakai kurir lain.",
            ]);
        }

        foreach ($aliases as $alias) {
            $lower = mb_strtolower($alias);
            if (isset($existingTokens[$lower])) {
                throw ValidationException::withMessages([
                    'aliases' => "Alias \"{$alias}\" sudah dipakai kurir lain. Alias harus unik.",
                ]);
            }
        }
    }
}
