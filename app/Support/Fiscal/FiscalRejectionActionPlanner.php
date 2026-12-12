<?php

namespace App\Support\Fiscal;

/**
 * Traduz rejeição SEFAZ + parametrização do tenant em passos acionáveis no ERP.
 */
final class FiscalRejectionActionPlanner
{
    public function __construct(
        private readonly FiscalRejectionErpPlaybook $playbook,
        private readonly SefazStatusCatalog $sefazCatalog,
    ) {}

    /**
     * @param  array<string, string>  $parametrizationMissing
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function plan(
        ?string $statusCode,
        ?string $statusMessage,
        array $parametrizationMissing,
        array $items,
    ): array {
        $steps = [];
        $message = mb_strtolower((string) $statusMessage);
        $nav = $this->playbook->build()['navegacao'];

        foreach ($parametrizationMissing as $key => $label) {
            $steps[] = $this->gateStep($key, (string) $label);
        }

        if ($this->matches($message, ['cbs', 'ibs', 'ibscbs', 'class tribut', 'classtrib', 'cst'])) {
            $steps = array_merge($steps, $this->ibsCbsSteps($items, $nav, $message));
        }

        if ($this->matches($message, ['ncm'])) {
            $steps[] = $this->step(
                'Revisar NCM dos itens',
                $nav['produto']['menu'].' e '.$nav['ncm']['menu'].'. Confira NCM do produto e tabela fiscal.',
                'update_product',
                'products',
            );
        }

        if ($this->matches($message, ['icms', 'difal', 'fcp', 'st'])) {
            $steps[] = $this->step(
                'Revisar ICMS / DIFAL / ST',
                $nav['tributacao']['menu'].' (regras ICMS e por UF). Vendas interestaduais: '.$nav['icms_interestadual']['menu'].'.',
                'update_tax_group_rules',
                'tax_groups',
            );
        }

        if ($this->matches($message, ['cfop'])) {
            $steps[] = $this->step(
                'Revisar CFOP / natureza de operação',
                $nav['natureza_operacao']['menu'].' — CFOP deve refletir operação (venda, remessa locação RN-FAT-26).',
                'update_operation_nature',
                'operation_natures',
            );
        }

        if ($this->matches($message, ['destinat', 'tomador', 'cpf', 'cnpj', 'endereço', 'endereco', 'municipio', 'município'])) {
            $steps[] = $this->step(
                'Revisar destinatário',
                $nav['cliente']['menu'].' — documento, endereço principal e IBGE.',
                'update_partner',
                'partners',
            );
        }

        if ($this->matches($message, ['emitente', 'certificado', 'inscrição estadual', 'inscricao estadual'])) {
            $steps[] = $this->step(
                'Revisar filial emitente',
                $nav['filial']['menu'].' — CRT, regime, IE, IBGE, UF, certificado A1.',
                'update_branch',
                'branches',
            );
        }

        $hint = $this->sefazCatalog->explain($statusCode);
        if ($hint !== null) {
            foreach ($hint['erp_actions'] as $line) {
                $steps[] = [
                    'title' => 'Catálogo cStat '.$statusCode,
                    'detail' => $line,
                    'priority' => 'medium',
                    'automation_tool' => null,
                    'entity' => null,
                ];
            }
        }

        if ($steps === []) {
            $steps[] = [
                'title' => 'Analisar motivo SEFAZ e cadastros vinculados',
                'detail' => 'Compare status_message com filial, cliente, produtos e grupos tributários dos itens; reemita após ajuste (CC-e não substitui dados fiscais do item).',
                'priority' => 'high',
                'automation_tool' => null,
                'entity' => null,
            ];
        }

        $steps[] = [
            'title' => 'Reenviar NF-e',
            'detail' => 'Após correções: na venda use Reenviar NF-e ou '.$nav['monitor_fiscal']['menu'].'. Aguarde cooldown se cStat 656.',
            'priority' => 'low',
            'automation_tool' => 'propose_retransmit_fiscal_document',
            'entity' => 'fiscal_documents',
        ];

        return $this->dedupe($steps);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $nav
     * @return list<array<string, mixed>>
     */
    private function ibsCbsSteps(array $items, array $nav, string $message): array
    {
        $steps = [];

        $steps[] = $this->step(
            'Ajustar regras IBS/CBS no grupo tributário',
            $nav['tributacao']['menu'].' → regra IBS/CBS: CST, cClassTrib, alíquotas CBS/IBS (RN-FAT-10, RN-FAT-11, RN-FAT-15). '
            .'Erros de “alíquota CBS inválida” costumam ser percentual fora do permitido ou incoerente com o CST/cClassTrib.',
            'update_tax_group_rules',
            'tax_groups',
        );

        foreach ($items as $index => $item) {
            $nItem = $index + 1;
            if ($this->matches($message, ["nitem: {$nItem}", "nitem {$nItem}"])) {
                $name = $item['description'] ?? 'item '.$nItem;
                $group = $item['tax_group_name'] ?? null;
                $steps[] = [
                    'title' => "Item {$nItem} ({$name})",
                    'detail' => 'Grupo tributário: '.($group ?? '—')
                        .'; CST IBS='.($item['cst_ibs'] ?? '—')
                        .', cClassTrib='.($item['class_trib'] ?? '—')
                        .', CBS%='.($item['cbs_rate'] ?? '—')
                        .'. Ajuste o grupo vinculado ao produto.',
                    'priority' => 'high',
                    'automation_tool' => 'update_tax_group_rules',
                    'entity' => 'tax_groups',
                    'tax_group_id' => $item['tax_group_id'] ?? null,
                    'product_id' => $item['product_id'] ?? null,
                ];
            }
        }

        return $steps;
    }

    /**
     * @return array<string, mixed>
     */
    private function gateStep(string $key, string $label): array
    {
        $map = $this->playbook->build()['parametrizacao_gate'];
        $where = $map[$key] ?? 'Ver cadastro relacionado no menu correspondente.';

        [$tool, $entity] = match (true) {
            str_starts_with($key, 'branch.') => ['update_branch', 'branches'],
            str_starts_with($key, 'partner.') => ['update_partner', 'partners'],
            str_contains($key, 'tax_group') => ['update_tax_group_rules', 'tax_groups'],
            str_starts_with($key, 'product.') => ['update_product', 'products'],
            default => [null, null],
        };

        return [
            'title' => 'Parametrização pendente (RN-FAT-04)',
            'detail' => $label.' — '.$where,
            'priority' => 'high',
            'automation_tool' => $tool,
            'entity' => $entity,
            'gate_key' => $key,
        ];
    }

    /**
     * @param  array<string, mixed>  $nav
     * @return array<string, mixed>
     */
    private function step(string $title, string $detail, ?string $tool, ?string $entity): array
    {
        return [
            'title' => $title,
            'detail' => $detail,
            'priority' => 'high',
            'automation_tool' => $tool,
            'entity' => $entity,
        ];
    }

    /**
     * @param  list<string>  $needles
     */
    private function matches(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, mb_strtolower($needle))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    private function dedupe(array $steps): array
    {
        $seen = [];
        $out = [];

        foreach ($steps as $step) {
            $key = ($step['title'] ?? '').'|'.($step['detail'] ?? '');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $step;
        }

        return $out;
    }
}
