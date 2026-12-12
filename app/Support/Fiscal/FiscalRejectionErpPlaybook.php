<?php

namespace App\Support\Fiscal;

/**
 * Conhecimento operacional do Gestão Hub para diagnóstico de NF-e rejeitada (fonte estática + docs RN-FAT).
 */
final class FiscalRejectionErpPlaybook
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'produto' => 'Gestão Hub — ERP locação + vendas + fiscal NF-e/NFS-e',
            'fluxo_nfe_venda' => [
                'faturar' => 'Operação → Vendas → abrir pedido → Faturar (emite NF-e, lança financeiro/estoque conforme regras).',
                'rejeitada' => 'Documento fica rejected com status_code/status_message; pedido permanece faturável/ajustável conforme status comercial.',
                'reenviar' => 'Após corrigir cadastro: Reenviar NF-e na venda ou Monitor fiscal → emitir; ERP zera numeração/chave em rejeição (exceto cStat 656) e transmite de novo.',
                'autorizada' => 'DANFE disponível; venda pode ir para finalizada quando financeiro alinhado.',
            ],
            'navegacao' => [
                'filial' => ['menu' => 'Organização → Filiais', 'entidade' => 'branches', 'tool_correcao' => 'update_branch'],
                'cliente' => ['menu' => 'Comercial → Clientes', 'entidade' => 'partners', 'tool_correcao' => 'update_partner'],
                'produto' => ['menu' => 'Cadastros → Produtos', 'entidade' => 'products', 'tool_correcao' => 'update_product'],
                'tributacao' => ['menu' => 'Fiscal → Grupos tributários', 'entidade' => 'tax_groups', 'tool_correcao' => 'update_tax_group_rules'],
                'ncm' => ['menu' => 'Fiscal → NCM', 'entidade' => 'ncms', 'tool_correcao' => 'update_ncm'],
                'natureza_operacao' => ['menu' => 'Fiscal → Naturezas de operação', 'entidade' => 'operation_natures', 'tool_correcao' => 'update_operation_nature'],
                'icms_interestadual' => ['menu' => 'Fiscal → Alíquotas interestaduais', 'entidade' => 'interstate_rates', 'tool_correcao' => 'update_interstate_rate'],
                'monitor_fiscal' => ['menu' => 'Fiscal → Documentos fiscais (NF-e / NFS-e / NFC-e)', 'entidade' => 'fiscal_documents'],
                'venda' => ['menu' => 'Operação → Vendas', 'entidade' => 'commercial_documents type=sale'],
            ],
            'rn_fat_relevantes' => [
                'RN-FAT-04' => 'Parametrização mínima antes de faturar: filial (CRT, regime, IE se CRT=3, IBGE, UF), tomador (documento, endereço/IBGE), tributação dos itens.',
                'RN-FAT-10' => 'Base IBS/CBS exclui ICMS, ISS, PIS e COFINS do item (UB16-10).',
                'RN-FAT-11' => 'Cronograma 2026: CBS 0,9% + IBS UF 0,1% (ajustar conforme ano de emissão).',
                'RN-FAT-15' => 'Par CST + cClassTrib obrigatório no grupo tributário (IBS/CBS) para emissões ≥ 2026.',
                'RN-FAT-26' => 'CFOP de remessa vs venda — frota/locação usa CFOP de operação, não venda genérica errada.',
            ],
            'parametrizacao_gate' => [
                'branch.crt' => 'Filial → aba Fiscal → CRT.',
                'branch.tax_regime' => 'Filial → regime tributário.',
                'branch.state_registration' => 'Filial → IE (obrigatória se CRT=3).',
                'branch.ibge_code' => 'Filial → código IBGE do município.',
                'branch.address_state' => 'Filial → UF no endereço.',
                'partner.document' => 'Cliente → CPF/CNPJ ou documento estrangeiro/NIF.',
                'partner.address' => 'Cliente → endereço principal com município e IBGE.',
                'tax_group.class_trib' => 'Grupo tributário → regra IBS/CBS → CST + cClassTrib.',
                'product.service_activity_id' => 'Produto serviço → atividade LC 116 vinculada.',
            ],
            'campos_tributacao_ibs_cbs' => [
                'onde' => 'Fiscal → Grupos tributários → editar grupo → regras IBS/CBS (ou update_tax_group_rules).',
                'campos' => [
                    'cst_code' => 'CST IBS/CBS (ex.: 000 locação móvel padrão RN-FAT-15).',
                    'class_trib_code' => 'cClassTrib (ex.: 000001).',
                    'cbs_rate' => 'Alíquota CBS % — deve ser coerente com cronograma (2026: 0,9).',
                    'ibs_state_rate' => 'Alíquota IBS UF % — 2026: 0,1.',
                    'ibs_municipal_rate' => 'IBS municipal quando aplicável.',
                ],
                'vinculo_produto' => 'Produto → grupo tributário default (default_tax_group_id); NF-e usa tributação do produto/grupo na geração XML.',
            ],
            'cce_limites' => 'CC-e não altera NCM, CST, destinatário, CFOP, valores ou IBS/CBS — corrija cadastro/pedido e reemita NF-e.',
            'correcao_automatica' => 'Assistente pode propor alterações via tools (update_*); usuário confirma cada card (RN-IA-02). Retransmissão só com propose_retransmit_fiscal_document após pedido explícito.',
        ];
    }
}
