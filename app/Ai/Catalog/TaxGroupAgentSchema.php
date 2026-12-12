<?php

namespace App\Ai\Catalog;

use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxSituationCodeCache;
use App\Support\Tql\TaxGroupTqlFields;

final class TaxGroupAgentSchema
{
    public function __construct(
        private readonly TaxSituationCodeCache $taxCodes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $codes = $this->taxCodes->all();

        return [
            'domain' => 'tax_groups',
            'modelo' => [
                'tabela' => 'tax_groups',
                'campos_essenciais' => [
                    'name' => 'Nome (obrigatório)',
                    'description' => 'Descrição',
                    'is_default' => 'Grupo padrão (só um por tenant)',
                    'active' => 'Ativo/inativo',
                ],
                'regras_tributarias' => [
                    'icms' => 'Regra geral: CST, alíquota, redução BC, FCP, ST, diferimento, DIFAL',
                    'icms_scoped_rules' => 'Variações ICMS padrão por filial e/ou naturezas (branch_id, operation_nature_ids + campos ICMS)',
                    'ipi' => 'Regra geral IPI',
                    'ipi_scoped_rules' => 'Variações IPI por filial/natureza',
                    'pis' => 'Regra geral PIS',
                    'pis_scoped_rules' => 'Variações PIS por filial/natureza',
                    'cofins' => 'Regra geral COFINS',
                    'cofins_scoped_rules' => 'Variações COFINS por filial/natureza',
                    'ibs_cbs' => 'Regra geral IBS/CBS (tax_classification + class_trib_code, CST, CBS/IBS)',
                    'ibs_cbs_scoped_rules' => 'Variações IBS/CBS por filial/natureza',
                    'state_rules' => 'ICMS por UF destino + filial + naturezas (state_code obrigatório)',
                    'precedencia' => 'RN-FAT-47: filial+natureza → filial+qualquer natureza → todas+natureza → geral',
                    'escopo' => 'Regra geral (icms, ipi, …): branch_id sempre null; operation_nature_ids vazio = todas as operações. *_scoped_rules: filial obrigatória + naturezas (vazio = todas).',
                    'nomes' => 'branch_name e operation_nature_names resolvem para UUID (não inferir filial/natureza única).',
                ],
            ],
            'codigos_situacao' => collect($codes)->map(fn ($options, $type) => [
                'type' => $type,
                'codes' => collect($options)->take(5)->pluck('code')->all(),
                'total' => count($options),
            ])->values()->all(),
            'filiais' => Branch::query()->orderBy('name')->limit(25)->get(['id', 'name', 'active'])->all(),
            'naturezas_operacao' => OperationNature::query()
                ->where('active', true)
                ->orderBy('name')
                ->limit(40)
                ->get(['id', 'name', 'cfop_internal', 'cfop_interstate'])
                ->all(),
            'grupos_cadastrados' => TaxGroup::query()
                ->where('active', true)
                ->orderBy('name')
                ->limit(15)
                ->get(['id', 'name', 'is_default'])
                ->map(fn (TaxGroup $group) => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'is_default' => $group->is_default,
                ])
                ->all(),
            'consulta' => [
                'tql_fields' => array_keys(TaxGroupTqlFields::definitions()),
            ],
            'tools' => [
                'get_tax_group_schema' => 'Schema e regras',
                'query_tax_groups' => 'Listar grupos tributários',
                'get_tax_group' => 'Grupo + regras completas',
                'create_tax_group' => 'Cadastrar (confirmação UI)',
                'update_tax_group' => 'Atualizar metadados e regras (confirmação UI)',
                'update_tax_group_rules' => 'Atualizar só regras (confirmação UI)',
                'delete_tax_group' => 'Excluir (confirmação UI)',
                'propose_tax_group_list_filter' => 'Filtrar listagem TQL',
            ],
            'identificacao' => [
                'tax_group_id' => 'UUID retornado por query ou create',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
