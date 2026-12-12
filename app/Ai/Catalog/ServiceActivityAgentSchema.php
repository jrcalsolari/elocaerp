<?php

namespace App\Ai\Catalog;

use App\Support\Tql\ServiceActivityTqlFields;

final class ServiceActivityAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'service_activities',
            'modelo' => [
                'tabela' => 'service_activities',
                'campos_essenciais' => [
                    'description' => 'Descrição da atividade (obrigatório)',
                    'service_code' => 'Código LC 116 (único, opcional)',
                    'iss_rate' => 'Alíquota ISS % (0-100)',
                    'iss_exigibility' => 'Exigibilidade ISS: 1=Exigível, 2=Não incidência, 3=Isenção, 4=Exportação, 5=Imunidade, 6=Suspensa judicial, 7=Suspensa administrativa',
                    'incidence_ibge' => 'Código IBGE município incidência (7 dígitos)',
                    'taxation_code' => 'cTribMun',
                    'nbs_code' => 'Código NBS (9 dígitos, catálogo central)',
                    'active' => 'Ativo/inativo',
                ],
                'retencoes_opcionais' => [
                    'pis_rate', 'cofins_rate', 'csll_rate', 'ir_rate', 'inss_rate',
                    'tp_imunidade', 'n_processo',
                ],
            ],
            'consulta' => [
                'tql_fields' => array_keys(ServiceActivityTqlFields::definitions()),
            ],
            'tools' => [
                'get_service_activity_schema' => 'Schema e regras',
                'query_service_activities' => 'Listar atividades',
                'lookup_service_activities' => 'Buscar por código/descrição → UUID',
                'lookup_lc116' => 'Consultar catálogo LC 116 oficial para preencher código/descrição',
                'create_service_activity' => 'Cadastrar (confirmação UI)',
                'update_service_activity' => 'Atualizar (confirmação UI)',
                'delete_service_activity' => 'Excluir (confirmação UI)',
                'propose_service_activity_list_filter' => 'Filtrar listagem TQL',
            ],
            'identificacao' => [
                'service_activity_id' => 'UUID retornado por lookup ou create',
                'service_code' => 'Código LC 116 — único no tenant (RN-UNQ-FIS-03)',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
