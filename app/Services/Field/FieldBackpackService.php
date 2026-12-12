<?php

namespace App\Services\Field;

use App\Models\Branch;
use App\Models\FieldTechnician;
use App\Models\Warehouse;

class FieldBackpackService
{
    public function __construct(private readonly FieldModuleRegistry $modules) {}

    public function ensureForTechnician(FieldTechnician $technician): ?Warehouse
    {
        if (! $this->modules->isEnabled('stock')) {
            return null;
        }

        $existing = Warehouse::query()
            ->where('is_field_backpack', true)
            ->where('field_technician_id', $technician->id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $branchId = Branch::query()->where('active', true)->value('id');
        $name = 'Mochila — '.($technician->partner?->name ?? $technician->id);

        return Warehouse::query()->create([
            'name' => $name,
            'code' => 'MOCHILA-'.substr($technician->id, 0, 8),
            'branch_id' => $branchId,
            'active' => true,
            'is_field_backpack' => true,
            'field_technician_id' => $technician->id,
        ]);
    }
}
