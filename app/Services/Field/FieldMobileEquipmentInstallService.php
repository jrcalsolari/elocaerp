<?php

namespace App\Services\Field;

use App\Models\Asset;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FieldVisitAsset;
use Illuminate\Validation\ValidationException;

class FieldMobileEquipmentInstallService
{
    public function __construct(private readonly FieldModuleRegistry $modules) {}

    public function install(FieldTechnician $technician, FieldVisit $visit, Asset $asset): FieldVisitAsset
    {
        if (! $this->modules->isEnabled('equipments')) {
            throw ValidationException::withMessages(['asset_id' => ['Módulo equipamentos desabilitado.']]);
        }

        if ($visit->responsible_technician_id !== $technician->id) {
            throw ValidationException::withMessages(['field_visit_id' => ['Visita não pertence ao técnico.']]);
        }

        return FieldVisitAsset::query()->firstOrCreate(
            [
                'field_visit_id' => $visit->id,
                'asset_id' => $asset->id,
            ],
            ['installed_at' => now()],
        );
    }
}
