<?php

namespace App\Support\Tql;

class AssetTqlFields
{
    public static function definitions(): array
    {
        return [
            'serial_number' => ['column' => 'serial_number', 'kind' => 'text'],
            'asset_tag' => ['column' => 'asset_tag', 'kind' => 'text'],
            'status' => ['column' => 'status', 'kind' => 'select'],
            'warehouse' => ['column' => 'warehouse_id', 'kind' => 'relation'],
            'branch' => ['column' => 'branch_id', 'kind' => 'relation'],
            'is_company_owned' => ['column' => 'is_company_owned', 'kind' => 'bool'],
            'field_fleet_enabled' => ['column' => 'field_fleet_enabled', 'kind' => 'bool'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'serial_number' => 'Nº série',
            'asset_tag' => 'Patrimônio',
            'status' => 'Situação',
            'warehouse' => 'Depósito',
            'branch' => 'Filial',
            'is_company_owned' => 'Patrimônio da empresa',
            'field_fleet_enabled' => 'Frota Field',
            'created_at' => 'Cadastrado em',
        ];
    }
}
