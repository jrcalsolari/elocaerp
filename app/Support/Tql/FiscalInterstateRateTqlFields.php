<?php

namespace App\Support\Tql;

use App\Support\CodedOptionLabel;

class FiscalInterstateRateTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        $states = self::stateValues();

        return [
            'origin_state' => ['column' => 'origin_state', 'kind' => 'select', 'values' => $states],
            'dest_state' => ['column' => 'dest_state', 'kind' => 'select', 'values' => $states],
            'rate_percent' => ['column' => 'rate_percent', 'kind' => 'number'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'origin_state' => 'UF origem',
            'dest_state' => 'UF destino',
            'rate_percent' => 'Alíquota (%)',
            'active' => 'Ativo',
            'created_at' => 'Cadastrado em',
        ];
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function stateValues(): array
    {
        return collect(config('locerp.brazilian_states', []))
            ->map(fn ($label, $code) => ['id' => $code, 'name' => CodedOptionLabel::format($code, $label)])
            ->values()
            ->all();
    }
}
