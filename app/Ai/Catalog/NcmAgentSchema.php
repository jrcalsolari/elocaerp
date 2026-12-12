<?php

namespace App\Ai\Catalog;

use App\Support\Tql\NcmTqlFields;

final class NcmAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'ncms',
            'modelo' => [
                'tabela' => 'ncms',
                'campos_essenciais' => [
                    'code' => 'Código NCM 8 dígitos (único)',
                    'description' => 'Descrição (BrasilAPI se vazio no create)',
                    'start_date' => 'Início vigência',
                    'end_date' => 'Fim vigência',
                    'act_type' => 'Tipo ato legal',
                    'act_number' => 'Número ato',
                    'act_year' => 'Ano ato',
                ],
            ],
            'consulta' => [
                'tql_fields' => array_keys(NcmTqlFields::definitions()),
            ],
            'tools' => [
                'get_ncm_schema' => 'Schema e regras',
                'query_ncms' => 'Listar NCMs',
                'lookup_ncms' => 'Buscar por código/descrição → UUID',
                'create_ncm' => 'Cadastrar (confirmação UI)',
                'update_ncm' => 'Atualizar (confirmação UI)',
                'delete_ncm' => 'Excluir soft delete (confirmação UI)',
                'sync_ncms' => 'Sincronizar catálogo BrasilAPI (confirmação UI)',
            ],
            'identificacao' => [
                'ncm_id' => 'UUID retornado por lookup ou create',
                'code' => 'Código NCM — use lookup antes de criar duplicata',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
