<?php

namespace App\Services\Fiscal;

/**
 * Extrai impostos de blocos imposto/ICMSTot de NF-e importada para fiscal_document_taxes.
 */
class FiscalXmlTaxExtractor
{
    /**
     * @return list<array{tax_code: string, base_amount: float, rate: float, amount: float, groups: array<string, mixed>}>
     */
    public function extractFromItem(object $imposto): array
    {
        $taxes = [];

        $this->extractIcmsBlock($imposto, $taxes);
        $this->extractSimpleBlock($imposto, 'IPI', 'IPI', $taxes, ['IPITrib', 'IPINT']);
        $this->extractSimpleBlock($imposto, 'II', 'II', $taxes);
        $this->extractSimpleBlock($imposto, 'ISSQN', 'ISS', $taxes);
        $this->extractPisCofins($imposto, $taxes);
        $this->extractReformBlock($imposto, $taxes);

        return $taxes;
    }

    /**
     * @return array<string, mixed>
     */
    public function extractIcmsTot(object $icmsTot): array
    {
        $fields = [
            'vBC', 'vICMS', 'vICMSDeson', 'vFCPUFDest', 'vICMSUFDest', 'vICMSUFRemet',
            'vFCP', 'vBCST', 'vST', 'vFCPST', 'vFCPSTRet',
            'vProd', 'vFrete', 'vSeg', 'vDesc', 'vII', 'vIPI', 'vIPIDevol', 'vPIS',
            'vCOFINS', 'vOutro', 'vNF', 'vTotTrib',
            'vICMSMono', 'vICMSMonoRet', 'vICMSMonoReten', 'qBCMono', 'vICMSMonoOp', 'vICMSMonoDif',
        ];

        $totals = [];
        foreach ($fields as $field) {
            if (isset($icmsTot->{$field})) {
                $totals[$field] = $this->float($icmsTot->{$field});
            }
        }

        return $totals;
    }

    /**
     * @param  list<array{tax_code: string, base_amount: float, rate: float, amount: float, groups: array<string, mixed>}>  $taxes
     */
    private function extractIcmsBlock(object $imposto, array &$taxes): void
    {
        if (! isset($imposto->ICMS)) {
            return;
        }

        foreach (get_object_vars($imposto->ICMS) as $variant => $block) {
            if (! is_object($block)) {
                continue;
            }

            $groups = [
                'variant' => (string) $variant,
                'cst' => (string) ($block->CST ?? $block->CSOSN ?? ''),
                'orig' => isset($block->orig) ? (string) $block->orig : null,
                'mod_bc' => isset($block->modBC) ? (string) $block->modBC : null,
                'mod_bcst' => isset($block->modBCST) ? (string) $block->modBCST : null,
                'p_mvast' => isset($block->pMVAST) ? $this->float($block->pMVAST) : null,
            ];

            $this->pushTax($taxes, 'ICMS', $block, [
                'base' => 'vBC',
                'rate' => 'pICMS',
                'amount' => 'vICMS',
            ], $groups);

            $this->pushTax($taxes, 'ST', $block, [
                'base' => 'vBCST',
                'rate' => 'pICMSST',
                'amount' => 'vICMSST',
            ], $groups);

            $this->pushTax($taxes, 'FCP', $block, [
                'base' => 'vBCFCP',
                'rate' => 'pFCP',
                'amount' => 'vFCP',
            ], $groups);

            $this->pushTax($taxes, 'FCP_ST', $block, [
                'base' => 'vBCFCPST',
                'rate' => 'pFCPST',
                'amount' => 'vFCPST',
            ], $groups);

            $this->pushTax($taxes, 'ICMS_DESON', $block, [
                'base' => 'vBC',
                'rate' => null,
                'amount' => 'vICMSDeson',
            ], array_merge($groups, [
                'mot_des_icms' => isset($block->motDesICMS) ? (string) $block->motDesICMS : null,
            ]));

            if (isset($block->vICMSOp, $block->vICMSDif)) {
                $this->pushTax($taxes, 'ICMS_DIF', $block, [
                    'base' => 'vICMSOp',
                    'rate' => 'pDif',
                    'amount' => 'vICMSDif',
                ], $groups);
            }
        }

        if (isset($imposto->ICMSUFDest) && is_object($imposto->ICMSUFDest)) {
            $block = $imposto->ICMSUFDest;
            $this->pushTax($taxes, 'DIFAL', $block, [
                'base' => 'vBCUFDest',
                'rate' => 'pICMSUFDest',
                'amount' => 'vICMSUFDest',
            ], [
                'v_icms_uf_remet' => $this->float($block->vICMSUFRemet ?? 0),
                'p_icms_inter' => $this->float($block->pICMSInter ?? 0),
                'p_icms_inter_part' => $this->float($block->pICMSInterPart ?? 0),
            ]);
        }
    }

    /**
     * @param  list<array{tax_code: string, base_amount: float, rate: float, amount: float, groups: array<string, mixed>}>  $taxes
     * @param  list<string>  $childTags
     */
    private function extractSimpleBlock(
        object $imposto,
        string $tag,
        string $taxCode,
        array &$taxes,
        array $childTags = [],
    ): void {
        if (! isset($imposto->{$tag})) {
            return;
        }

        $node = $imposto->{$tag};
        $block = $node;

        if ($childTags !== []) {
            foreach ($childTags as $child) {
                if (isset($node->{$child}) && is_object($node->{$child})) {
                    $block = $node->{$child};
                    break;
                }
            }
        }

        if (! is_object($block)) {
            return;
        }

        $this->pushTax($taxes, $taxCode, $block, [
            'base' => 'vBC',
            'rate' => match ($taxCode) {
                'IPI' => 'pIPI',
                'ISS' => 'vAliq',
                default => 'p'.str_replace('_', '', $taxCode),
            },
            'amount' => match ($taxCode) {
                'II' => 'vII',
                'ISS' => 'vISSQN',
                'IPI' => 'vIPI',
                default => 'v'.$taxCode,
            },
        ], [
            'cst' => (string) ($block->CST ?? ''),
            'c_enq' => isset($node->cEnq) ? (string) $node->cEnq : null,
        ]);
    }

    /**
     * @param  list<array{tax_code: string, base_amount: float, rate: float, amount: float, groups: array<string, mixed>}>  $taxes
     */
    private function extractPisCofins(object $imposto, array &$taxes): void
    {
        foreach ([
            ['tag' => 'PIS', 'code' => 'PIS', 'st' => 'PISST'],
            ['tag' => 'COFINS', 'code' => 'COFINS', 'st' => 'COFINSST'],
        ] as $config) {
            if (! isset($imposto->{$config['tag']})) {
                continue;
            }

            $node = $imposto->{$config['tag']};
            $block = $this->firstObjectChild($node) ?? $node;

            if (is_object($block)) {
                $this->pushTax($taxes, $config['code'], $block, [
                    'base' => 'vBC',
                    'rate' => 'p'.$config['code'],
                    'amount' => 'v'.$config['code'],
                ], ['cst' => (string) ($block->CST ?? '')]);
            }

            if (isset($imposto->{$config['st']}) && is_object($imposto->{$config['st']})) {
                $stBlock = $imposto->{$config['st']};
                $this->pushTax($taxes, $config['st'], $stBlock, [
                    'base' => 'vBC',
                    'rate' => 'p'.$config['code'],
                    'amount' => 'v'.$config['code'],
                ], []);
            }
        }
    }

    /**
     * @param  list<array{tax_code: string, base_amount: float, rate: float, amount: float, groups: array<string, mixed>}>  $taxes
     */
    private function extractReformBlock(object $imposto, array &$taxes): void
    {
        if (! isset($imposto->IS) && ! isset($imposto->IBSCBS)) {
            return;
        }

        if (isset($imposto->IS) && is_object($imposto->IS)) {
            $this->pushTax($taxes, 'IS', $imposto->IS, [
                'base' => 'vBCIS',
                'rate' => 'pIS',
                'amount' => 'vIS',
            ], []);
        }

        if (! isset($imposto->IBSCBS) || ! is_object($imposto->IBSCBS)) {
            return;
        }

        $ibs = $imposto->IBSCBS;
        $container = $ibs;

        if (isset($ibs->gIBSCBS) && is_object($ibs->gIBSCBS)) {
            $container = $ibs->gIBSCBS;
        }

        foreach ([
            ['code' => 'CBS', 'node' => 'gCBS', 'rate' => 'pCBS', 'amount' => 'vCBS'],
            ['code' => 'IBS_STATE', 'node' => 'gIBSUF', 'rate' => 'pIBSUF', 'amount' => 'vIBSUF'],
            ['code' => 'IBS_MUNICIPAL', 'node' => 'gIBSMun', 'rate' => 'pIBSMun', 'amount' => 'vIBSMun'],
        ] as $map) {
            if (! isset($container->{$map['node']}) || ! is_object($container->{$map['node']})) {
                continue;
            }
            $block = $container->{$map['node']};
            $this->pushTax($taxes, $map['code'], $block, [
                'base' => 'vBC',
                'rate' => $map['rate'],
                'amount' => $map['amount'],
            ], [
                'cst' => (string) ($ibs->CST ?? ''),
                'class_trib' => (string) ($ibs->cClassTrib ?? ''),
            ]);
        }
    }

    /**
     * @param  list<array{tax_code: string, base_amount: float, rate: float, amount: float, groups: array<string, mixed>}>  $taxes
     * @param  array{base: string, rate: ?string, amount: string}  $map
     * @param  array<string, mixed>  $groups
     */
    private function pushTax(array &$taxes, string $code, object $block, array $map, array $groups = []): void
    {
        $amount = isset($block->{$map['amount']}) ? $this->float($block->{$map['amount']}) : 0.0;
        $base = isset($block->{$map['base']}) ? $this->float($block->{$map['base']}) : 0.0;
        $rate = ($map['rate'] !== null && isset($block->{$map['rate']}))
            ? $this->float($block->{$map['rate']})
            : 0.0;

        if ($amount <= 0 && $base <= 0 && $rate <= 0 && ($groups['cst'] ?? '') === '') {
            return;
        }

        $taxes[] = [
            'tax_code' => $code,
            'base_amount' => $base,
            'rate' => $rate,
            'amount' => $amount,
            'groups' => array_filter($groups, fn ($v) => $v !== null && $v !== ''),
        ];
    }

    private function firstObjectChild(object $node): ?object
    {
        foreach (get_object_vars($node) as $value) {
            if (is_object($value)) {
                return $value;
            }
        }

        return null;
    }

    private function float(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
