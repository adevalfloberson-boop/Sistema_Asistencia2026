<?php

namespace App\Services;

use App\Models\BiometricDevice;
use App\Models\DeviceCommand;
use Illuminate\Support\Collection;

class DeviceInventorySummary
{
    /**
     * @param  Collection<int, BiometricDevice>  $devices
     * @return array{unique_users: int, physical_users: int, duplicate_copies: int, is_exact: bool}
     */
    public function summarize(Collection $devices): array
    {
        if ($devices->isEmpty()) {
            return [
                'unique_users' => 0,
                'physical_users' => 0,
                'duplicate_copies' => 0,
                'is_exact' => true,
            ];
        }

        $latestInventories = DeviceCommand::query()
            ->whereIn('biometric_device_id', $devices->pluck('id'))
            ->where('type', 'query_users')
            ->where('status', 'completed')
            ->latest('id')
            ->get(['id', 'biometric_device_id', 'result'])
            ->unique('biometric_device_id')
            ->keyBy('biometric_device_id');

        $inventories = $devices->map(function ($device) use ($latestInventories): ?Collection {
            $userIds = data_get($latestInventories->get($device->id)?->result, 'user_ids');

            if (! is_array($userIds)) {
                return null;
            }

            return collect($userIds)
                ->map(fn (mixed $userId): string => trim((string) $userId))
                ->filter(fn (string $userId): bool => $userId !== '')
                ->unique()
                ->values();
        });

        if ($inventories->contains(fn (?Collection $inventory): bool => $inventory === null)) {
            $physicalUsers = (int) $devices->sum('user_count');

            return [
                'unique_users' => $physicalUsers,
                'physical_users' => $physicalUsers,
                'duplicate_copies' => 0,
                'is_exact' => false,
            ];
        }

        $physicalUsers = $inventories->sum(fn (Collection $inventory): int => $inventory->count());
        $uniqueUsers = $inventories->flatten()->unique()->count();

        return [
            'unique_users' => $uniqueUsers,
            'physical_users' => $physicalUsers,
            'duplicate_copies' => max(0, $physicalUsers - $uniqueUsers),
            'is_exact' => true,
        ];
    }
}
