<?php

namespace App\Ai\Catalog;

use App\Support\Tql\FiscalInterstateRateTqlFields;

final class FiscalInterstateRateAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'interstate_rates',
            'modelo' => [
                'tabela' => 'fiscal_interstate_rates',
                'escopo' => 'Catálogo central (compartilhado entre tenants)',
                'campos_essenciais' => [
                    'origin_state' => 'UF origem (sigla)',
                    'dest_state' => 'UF destino (sigla)',
                    'rate_percent' => 'Alíquota interestadual (%)',
                    'active' => 'Ativo/inativo',
                ],
            ],
            'brazilian_states' => collect(config('locerp.brazilian_states', []))
                ->map(fn ($label, $code) => ['code' => $code, 'label' => $label])
                ->values()
                ->all(),
            'consulta' => [
                'tql_fields' => array_keys(FiscalInterstateRateTqlFields::definitions()),
            ],
            'tools' => [
                'get_interstate_rate_schema' => 'Schema e regras',
                'query_interstate_rates' => 'Listar alíquotas',
                'create_interstate_rate' => 'Cadastrar (confirmação UI)',
                'update_interstate_rate' => 'Atualizar (confirmação UI)',
                'delete_interstate_rate' => 'Excluir (confirmação UI)',
                'sync_interstate_rates' => 'Sincronizar tabela CONFAZ (confirmação UI)',
            ],
            'identificacao' => [
                'interstate_rate_id' => 'UUID do registro',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
