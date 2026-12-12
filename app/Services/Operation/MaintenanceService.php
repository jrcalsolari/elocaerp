<?php

namespace App\Services\Operation;

use App\Models\Maintenance;

class MaintenanceService
{
    public function open(string $assetId, array $data): Maintenance
    {
        return Maintenance::query()->create(array_merge($data, [
            'asset_id' => $assetId,
            'status' => 'open',
            'started_at' => now(),
        ]));
    }
}
