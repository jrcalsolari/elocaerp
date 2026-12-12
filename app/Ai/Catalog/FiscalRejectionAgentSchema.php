<?php

namespace App\Ai\Catalog;

use App\Support\Fiscal\FiscalRejectionErpPlaybook;

final class FiscalRejectionAgentSchema
{
    public function __construct(
        private readonly FiscalRejectionErpPlaybook $erpPlaybook,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $playbook = $this->erpPlaybook->build();

        return [
            'domain' => 'fiscal_nfe_rejection',
            'erp_playbook' => $playbook,
            'modelos_cadastro' => [
                'branches' => 'Filial: CRT, tax_regime, state_registration, ibge_code, address.state, certificado A1.',
                'partners' => 'Cliente: document/foreign_document/nif, endereço principal com ibge_code.',
                'products' => 'Produto: ncm_id, default_tax_group_id, control_mode, sale_enabled.',
                'tax_groups' => 'Grupo tributário: regra geral (icms, ipi, pis, cofins, ibs_cbs, state_rules) + configurações *_scoped_rules (branch_id ou branch_name; operation_nature_ids ou operation_nature_names). Precedência RN-FAT-47. update_tax_group_rules envia só o bloco a corrigir; não reescrever a geral para consertar escopo.',
                'operation_natures' => 'Natureza: CFOP, direção, tax_group_id padrão.',
            ],
            'tools' => [
                'get_fiscal_rejection_context' => 'Diagnóstico + erp_action_plan + dados vivos do tenant (sempre na 1ª resposta)',
                'get_fiscal_rejection_schema' => 'Este playbook completo (se precisar detalhar campos)',
                'explain_sefaz_status' => 'Catálogo cStat interno',
                'update_partner' => 'Corrigir destinatário (confirmação UI)',
                'update_branch' => 'Corrigir filial emitente',
                'update_product' => 'Corrigir produto/NCM/grupo default',
                'update_tax_group_rules' => 'Corrigir ICMS/PIS/COFINS/IBS-CBS',
                'update_ncm' => 'Corrigir cadastro NCM',
                'update_operation_nature' => 'Corrigir natureza de operação',
                'propose_retransmit_fiscal_document' => 'Retransmitir NF-e à SEFAZ (somente após o usuário pedir)',
            ],
            'confirmacao_ui' => 'RN-IA-02: mutações e reenvio exigem card de confirmação.',
        ];
    }
}
