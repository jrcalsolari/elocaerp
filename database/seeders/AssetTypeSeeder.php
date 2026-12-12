<?php

namespace Database\Seeders;

use App\Models\AssetType;
use Illuminate\Database\Seeder;

class AssetTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'key' => 'equipment',
                'name' => 'Equipamento',
                'sort_order' => 10,
                'field_groups' => [
                    'voltage' => ['label' => 'Tensão', 'type' => 'text'],
                    'power_kw' => ['label' => 'Potência (kW)', 'type' => 'number'],
                    'calibration_due_at' => ['label' => 'Vencimento laudo/calibração', 'type' => 'date'],
                ],
            ],
            [
                'key' => 'vehicle',
                'name' => 'Veículo',
                'sort_order' => 20,
                'field_groups' => [
                    'plate' => ['label' => 'Placa', 'type' => 'text'],
                    'renavam' => ['label' => 'RENAVAM', 'type' => 'text'],
                    'chassis' => ['label' => 'Chassi', 'type' => 'text'],
                    'color' => ['label' => 'Cor', 'type' => 'text'],
                    'fuel_type' => ['label' => 'Combustível', 'type' => 'text'],
                    'model_year' => ['label' => 'Ano modelo', 'type' => 'number'],
                ],
            ],
            [
                'key' => 'it',
                'name' => 'Informática',
                'sort_order' => 30,
                'field_groups' => [
                    'hostname' => ['label' => 'Hostname', 'type' => 'text'],
                    'mac_address' => ['label' => 'MAC', 'type' => 'text'],
                    'imei' => ['label' => 'IMEI', 'type' => 'text'],
                ],
            ],
            [
                'key' => 'container',
                'name' => 'Container / Evento',
                'sort_order' => 40,
                'field_groups' => [
                    'certificate_number' => ['label' => 'Certificado', 'type' => 'text'],
                    'certificate_due_at' => ['label' => 'Validade do laudo', 'type' => 'date'],
                ],
            ],
            [
                'key' => 'property',
                'name' => 'Imóvel',
                'sort_order' => 50,
                'field_groups' => [
                    'address_reference' => ['label' => 'Referência de endereço', 'type' => 'text'],
                    'area_m2' => ['label' => 'Área (m²)', 'type' => 'number'],
                ],
            ],
        ];

        foreach ($types as $type) {
            AssetType::query()->updateOrCreate(
                ['key' => $type['key']],
                $type,
            );
        }
    }
}
