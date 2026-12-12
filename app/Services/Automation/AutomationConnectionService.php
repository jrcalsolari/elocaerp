<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Models\AutomationConnection;
use App\Models\AutomationConnectionAction;
use App\Models\AutomationFieldMap;
use Illuminate\Support\Facades\DB;

final class AutomationConnectionService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?string $userId): AutomationConnection
    {
        return DB::transaction(function () use ($data, $userId): AutomationConnection {
            $connection = AutomationConnection::query()->create([
                'name' => $data['name'],
                'base_url' => $data['base_url'],
                'auth_type' => $data['auth_type'] ?? 'bearer',
                'credentials' => [
                    'token' => $data['token'] ?? null,
                    'header' => $data['header'] ?? null,
                    'value' => $data['header_value'] ?? null,
                ],
                'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 15),
                'enabled' => (bool) ($data['enabled'] ?? false),
                'created_by' => $userId,
            ]);

            if (! empty($data['action'])) {
                $this->syncAction($connection, $data['action'], $data['field_maps'] ?? []);
            }

            return $connection->load(['actions.fieldMaps']);
        });
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  list<array<string, mixed>>  $fieldMaps
     */
    private function syncAction(AutomationConnection $connection, array $action, array $fieldMaps): void
    {
        $saved = AutomationConnectionAction::query()->create([
            'automation_connection_id' => $connection->id,
            'name' => $action['name'],
            'http_method' => $action['http_method'] ?? 'POST',
            'path' => $action['path'] ?? '/',
            'enabled' => true,
        ]);

        foreach ($fieldMaps as $index => $map) {
            AutomationFieldMap::query()->create([
                'automation_connection_action_id' => $saved->id,
                'source_field' => $map['source_field'],
                'target_field' => $map['target_field'],
                'mode' => $map['mode'] ?? 'map',
                'fixed_value' => $map['fixed_value'] ?? null,
                'sort_order' => $index,
            ]);
        }
    }
}
