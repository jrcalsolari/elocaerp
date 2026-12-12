<?php

namespace App\Services\Fiscal;

use App\Enums\LineType;
use App\Models\FiscalDocument;
use App\Support\Fiscal\FiscalRates;

/**
 * XML interno NF-e grupo UB + DPS nacional (NT 2025.002-RTC / NFS-e nacional).
 *
 * @see https://www.nfe.fazenda.gov.br/portal/principal.aspx NT 2025.002-RTC
 * @see https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc NT 004
 */
class ReformXmlBuilder
{
    /**
     * @param  array<string, mixed>  $taxResult
     * @return array<string, mixed>
     */
    public function buildDpsPayload(FiscalDocument $document, array $taxResult): array
    {
        $reform = $taxResult['reform'] ?? [];
        $nfse = $taxResult['nfse'] ?? [];
        $cTribNac = $taxResult['c_trib_nac'] ?? FiscalRates::CTRIB_NAC_RENTAL_MOVABLE;
        $isRealty = $cTribNac === FiscalRates::CTRIB_NAC_RENTAL_REALTY;
        $tribMunLines = $nfse['tribMunLines'] ?? [];
        $tribMun = count($tribMunLines) > 1
            ? $tribMunLines
            : ($nfse['tribMun'] ?? ($tribMunLines[0] ?? []));

        $payload = [
            'infDPS' => [
                'cTribNac' => is_array($tribMun) && isset($tribMun[0])
                    ? ($tribMun[0]['cTribNac'] ?? $cTribNac)
                    : ($tribMun['cTribNac'] ?? $cTribNac),
                'vServ' => (float) $document->gross_amount,
                'vDesc' => (float) ($taxResult['unconditional_discount'] ?? 0),
                'tpEnteGov' => $document->partner?->tp_ente_gov,
            ],
            'valores' => [
                'trib' => [
                    'tribMun' => $tribMun,
                    'tribFed' => $nfse['tribFed'] ?? null,
                    'tribFedLines' => $nfse['tribFedLines'] ?? [],
                    'totTrib' => $nfse['totTrib'] ?? null,
                ],
            ],
            'regTrib' => $nfse['regTrib'] ?? null,
            'IBSCBS' => [
                'CST' => $reform['cst'] ?? FiscalRates::CST_IBS_INTEGRAL,
                'cClassTrib' => $reform['class_trib'] ?? FiscalRates::CLASS_TRIB_INTEGRAL,
                'cCredPres' => $reform['c_cred_pres'] ?? null,
                'cIndOp' => $reform['c_ind_op'] ?? 0,
                'gIBSUF' => $this->gIbs($reform, 'ibs_state'),
                'gIBSMun' => $this->gIbs($reform, 'ibs_municipal'),
                'gCBS' => $this->gIbs($reform, 'cbs'),
                'gIBSCBSTot' => $this->totals($reform),
                'gCompraGov' => $reform['g_compra_gov'] ?? null,
                'gTribRegular' => $reform['g_trib_regular'] ?? null,
                'gRed' => $reform['g_red'] ?? null,
            ],
            'gLocBensMoveis' => ($gLoc = $this->gLocBensMoveis($document, $taxResult)) !== [] ? $gLoc : null,
            'gLocacao' => $isRealty ? $this->gLocacao($document) : null,
            'tribMunLines' => $tribMunLines,
            'gAjusteBCLocImoveis' => $isRealty ? ['pRedBC' => $this->realtyReduction($reform)] : null,
            'skipDas' => $reform['skip_das'] ?? false,
        ];

        $payload['dps_xml'] = $this->buildDpsXml($document, $payload);

        return $payload;
    }

    /**
     * Serializa estrutura NT 004 com blocos serv/tribMun.
     *
     * @param  array<string, mixed>  $dpsPayload
     */
    public function buildDpsXml(FiscalDocument $document, array $dpsPayload): string
    {
        $inf = $dpsPayload['infDPS'] ?? [];
        $valores = $dpsPayload['valores'] ?? [];
        $trib = $valores['trib'] ?? [];
        $tribMunLines = $dpsPayload['tribMunLines'] ?? [];
        if ($tribMunLines === [] && isset($trib['tribMun'])) {
            $tribMunRaw = $trib['tribMun'];
            $tribMunLines = is_array($tribMunRaw) && isset($tribMunRaw[0])
                ? $tribMunRaw
                : [$tribMunRaw];
        }

        $vServ = number_format((float) ($inf['vServ'] ?? $document->gross_amount), FiscalRates::MONEY_DECIMALS, '.', '');
        $vDesc = number_format((float) ($inf['vDesc'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', '');
        $cTribNac = htmlspecialchars((string) ($inf['cTribNac'] ?? FiscalRates::CTRIB_NAC_RENTAL_MOVABLE));

        $servBlocks = '';
        foreach ($tribMunLines as $tribMun) {
            if (! is_array($tribMun)) {
                continue;
            }
            $servBlocks .= $this->servXmlBlock($tribMun);
        }

        $tribFedXml = $this->tribFedXml($trib['tribFed'] ?? []);
        $totTribXml = $this->totTribXml($trib['totTrib'] ?? []);
        $regTribXml = $this->regTribXml($dpsPayload['regTrib'] ?? []);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<DPS xmlns="http://www.gov.br/nfse">
  <infDPS>
    <cTribNac>{$cTribNac}</cTribNac>
    <vServ>{$vServ}</vServ>
    <vDesc>{$vDesc}</vDesc>
  </infDPS>
  <valores>
    <vServ>{$vServ}</vServ>
    <vDesc>{$vDesc}</vDesc>
    <trib>
      {$tribFedXml}
      {$totTribXml}
    </trib>
  </valores>
  {$regTribXml}
  {$servBlocks}
</DPS>
XML;
    }

    /**
     * @param  array<string, mixed>  $taxResult
     */
    public function buildNfeUbXml(FiscalDocument $document, array $taxResult): string
    {
        $reform = $taxResult['reform'] ?? [];
        $legacy = $taxResult['legacy'] ?? [];
        $nfse = $taxResult['nfse'] ?? [];
        $gIbsUf = $this->gIbs($reform, 'ibs_state');
        $gIbsMun = $this->gIbs($reform, 'ibs_municipal');
        $gCbs = $this->gIbs($reform, 'cbs');
        $totals = $this->totals($reform);
        $cIndOp = (int) ($reform['c_ind_op'] ?? 0);
        $cst = htmlspecialchars((string) ($reform['cst'] ?? FiscalRates::CST_IBS_INTEGRAL));
        $classTrib = htmlspecialchars((string) ($reform['class_trib'] ?? FiscalRates::CLASS_TRIB_INTEGRAL));

        $regular = '';
        if (! empty($reform['g_trib_regular'])) {
            $regular = sprintf(
                '<gTribRegular><CSTReg>%s</CSTReg><cClassTribReg>%s</cClassTribReg></gTribRegular>',
                htmlspecialchars((string) $reform['g_trib_regular']['CSTReg']),
                htmlspecialchars((string) $reform['g_trib_regular']['cClassTribReg']),
            );
        }

        $gRed = '';
        if (! empty($reform['g_red'])) {
            $gRed = sprintf(
                '<gRed><pRedIBS>%s</pRedIBS><pRedCBS>%s</pRedCBS></gRed>',
                number_format((float) $reform['g_red']['pRedIBS'], FiscalRates::ALIQ_DECIMALS, '.', ''),
                number_format((float) $reform['g_red']['pRedCBS'], FiscalRates::ALIQ_DECIMALS, '.', ''),
            );
        }

        $totTrib = $nfse['totTrib'] ?? [];
        $totTribXml = '';
        if ($totTrib !== []) {
            $totTribXml = sprintf(
                '<totTrib><pTotTribFed>%s</pTotTribFed><pTotTribEst>%s</pTotTribEst><pTotTribMun>%s</pTotTribMun><vTotTrib>%s</vTotTrib></totTrib>',
                number_format((float) ($totTrib['pTotTribFed'] ?? 0), 2, '.', ''),
                number_format((float) ($totTrib['pTotTribEst'] ?? 0), 2, '.', ''),
                number_format((float) ($totTrib['pTotTribMun'] ?? 0), 2, '.', ''),
                number_format((float) ($totTrib['vTotTrib'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            );
        }

        $icmsUfDest = $this->icmsUfDestXml($legacy['icms']['goods']['difal'] ?? null);
        $fcpBlock = $this->fcpXml($legacy['icms']['goods']['fcp'] ?? null);
        $stBlock = $this->stXml($legacy['icms']['goods']['st'] ?? null);
        $gCompraGov = $this->gCompraGovXml($reform['g_compra_gov'] ?? null);

        $infAd = htmlspecialchars($this->infAdProd($document, $taxResult));
        $icmsBlock = $this->legacyTaxXml('ICMS', $legacy['icms'] ?? []);
        $pisBlock = $this->legacyTaxXml('PIS', $legacy['pis'] ?? []);
        $cofinsBlock = $this->legacyTaxXml('COFINS', $legacy['cofins'] ?? []);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<IBSCBS xmlns="http://www.portalfiscal.inf.br/nfe">
  <CST>{$cst}</CST>
  <cClassTrib>{$classTrib}</cClassTrib>
  <cIndOp>{$cIndOp}</cIndOp>
  <gIBSCBS>
    <vBC>{$gCbs['vBC']}</vBC>
    <gIBSUF>
      <pIBSUF>{$gIbsUf['pAliq']}</pIBSUF>
      <pAliqEfet>{$gIbsUf['pAliqEfet']}</pAliqEfet>
      <vIBSUF>{$gIbsUf['vTrib']}</vIBSUF>
    </gIBSUF>
    <gIBSMun>
      <pIBSMun>{$gIbsMun['pAliq']}</pIBSMun>
      <pAliqEfet>{$gIbsMun['pAliqEfet']}</pAliqEfet>
      <vIBSMun>{$gIbsMun['vTrib']}</vIBSMun>
    </gIBSMun>
    <gCBS>
      <pCBS>{$gCbs['pAliq']}</pCBS>
      <pAliqEfet>{$gCbs['pAliqEfet']}</pAliqEfet>
      <vCBS>{$gCbs['vTrib']}</vCBS>
    </gCBS>
    {$gRed}
    {$regular}
  </gIBSCBS>
  <IBSCBSTot>
    <vBCIBSCBS>{$totals['vBC']}</vBCIBSCBS>
    <gIBS>
      <vIBSUF>{$totals['vIBSUF']}</vIBSUF>
      <vIBSMun>{$totals['vIBSMun']}</vIBSMun>
      <vIBS>{$totals['vIBS']}</vIBS>
    </gIBS>
    <vCBS>{$totals['vCBS']}</vCBS>
  </IBSCBSTot>
  {$totTribXml}
  {$gCompraGov}
  {$fcpBlock}
  {$stBlock}
  {$icmsUfDest}
  {$icmsBlock}
  {$pisBlock}
  {$cofinsBlock}
  <infAdProd>{$infAd}</infAdProd>
</IBSCBS>
XML;
    }

    /**
     * @param  array<string, mixed>  $tribMun
     */
    private function servXmlBlock(array $tribMun): string
    {
        $cTribNac = htmlspecialchars((string) ($tribMun['cTribNac'] ?? ''));
        $tribMunInner = $this->tribMunXml($tribMun);

        return "<serv><cTribNac>{$cTribNac}</cTribNac>{$tribMunInner}</serv>";
    }

    /**
     * @param  array<string, mixed>  $tribMun
     */
    private function tribMunXml(array $tribMun): string
    {
        $fields = [
            'cTribMun' => $tribMun['cTribMun'] ?? null,
            'cNBS' => $tribMun['cNBS'] ?? null,
            'tribISSQN' => $tribMun['tribISSQN'] ?? '4',
            'exigISSQN' => $tribMun['exigISSQN'] ?? '2',
            'tpRetISSQN' => $tribMun['tpRetISSQN'] ?? '1',
            'cLocEmi' => $tribMun['cLocEmi'] ?? null,
            'cLocPrestacao' => $tribMun['cLocPrestacao'] ?? null,
            'cLocIncid' => $tribMun['cLocIncid'] ?? null,
        ];

        $inner = '';
        foreach ($fields as $tag => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $inner .= sprintf('<%s>%s</%s>', $tag, htmlspecialchars((string) $value), $tag);
        }

        $inner .= sprintf(
            '<vBC>%s</vBC><pAliq>%s</pAliq><vISSQN>%s</vISSQN><vISSRet>%s</vISSRet>',
            number_format((float) ($tribMun['vBC'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($tribMun['pAliq'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($tribMun['vISSQN'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($tribMun['vISSRet'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );

        return "<tribMun>{$inner}</tribMun>";
    }

    /**
     * @param  array<string, mixed>  $tribFed
     */
    private function tribFedXml(array $tribFed): string
    {
        if ($tribFed === []) {
            return '';
        }

        return sprintf(
            '<tribFed><CST>%s</CST><vBCPisCofins>%s</vBCPisCofins><pAliqPis>%s</pAliqPis><pAliqCofins>%s</pAliqCofins><vPis>%s</vPis><vCofins>%s</vCofins><tpRetPisCofins>%s</tpRetPisCofins><vRetPis>%s</vRetPis><vRetCofins>%s</vRetCofins><vRetCSLL>%s</vRetCSLL></tribFed>',
            htmlspecialchars((string) ($tribFed['CST'] ?? '01')),
            number_format((float) ($tribFed['vBCPisCofins'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($tribFed['pAliqPis'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($tribFed['pAliqCofins'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($tribFed['vPis'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($tribFed['vCofins'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            htmlspecialchars((string) ($tribFed['tpRetPisCofins'] ?? '0')),
            number_format((float) ($tribFed['vRetPis'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($tribFed['vRetCofins'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($tribFed['vRetCSLL'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );
    }

    /**
     * @param  array<string, mixed>  $totTrib
     */
    private function totTribXml(array $totTrib): string
    {
        if ($totTrib === []) {
            return '';
        }

        return sprintf(
            '<totTrib><pTotTribFed>%s</pTotTribFed><pTotTribEst>%s</pTotTribEst><pTotTribMun>%s</pTotTribMun><vTotTrib>%s</vTotTrib></totTrib>',
            number_format((float) ($totTrib['pTotTribFed'] ?? 0), 2, '.', ''),
            number_format((float) ($totTrib['pTotTribEst'] ?? 0), 2, '.', ''),
            number_format((float) ($totTrib['pTotTribMun'] ?? 0), 2, '.', ''),
            number_format((float) ($totTrib['vTotTrib'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );
    }

    /**
     * @param  array<string, mixed>  $regTrib
     */
    private function regTribXml(array $regTrib): string
    {
        if ($regTrib === []) {
            return '';
        }

        return sprintf(
            '<regTrib><opSimpNac>%s</opSimpNac><regEspTrib>%s</regEspTrib></regTrib>',
            htmlspecialchars((string) ($regTrib['opSimpNac'] ?? '1')),
            htmlspecialchars((string) ($regTrib['regEspTrib'] ?? '0')),
        );
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function legacyTaxXml(string $tag, array $block): string
    {
        if (($block['amount'] ?? 0) <= 0 && ($block['rate'] ?? 0) <= 0) {
            return '';
        }

        $cst = htmlspecialchars((string) ($block['cst'] ?? ''));
        $rate = number_format((float) ($block['rate'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', '');
        $amount = number_format((float) ($block['amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', '');

        return "<{$tag}><CST>{$cst}</CST><pAliq>{$rate}</pAliq><vTrib>{$amount}</vTrib></{$tag}>";
    }

    /**
     * @param  array<string, mixed>  $reform
     * @return array{vBC: string, pAliq: string, pAliqEfet: string, vTrib: string}
     */
    private function gIbs(array $reform, string $key): array
    {
        $block = $reform[$key] ?? [];
        $nominal = (float) ($block['nominal_rate'] ?? $block['rate'] ?? 0);
        $effective = (float) ($block['rate'] ?? 0);
        $amount = number_format((float) ($block['amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', '');
        $base = number_format((float) ($block['base'] ?? $reform['cbs']['base'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', '');

        return [
            'vBC' => $base,
            'pAliq' => number_format($nominal, FiscalRates::ALIQ_DECIMALS, '.', ''),
            'pAliqEfet' => number_format($effective, FiscalRates::ALIQ_DECIMALS, '.', ''),
            'vTrib' => $amount,
        ];
    }

    /**
     * @param  array<string, mixed>  $reform
     * @return array<string, string>
     */
    private function totals(array $reform): array
    {
        $uf = (float) ($reform['ibs_state']['amount'] ?? 0);
        $mun = (float) ($reform['ibs_municipal']['amount'] ?? 0);
        $cbs = (float) ($reform['cbs']['amount'] ?? 0);

        return [
            'vBC' => number_format((float) ($reform['cbs']['base'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            'vIBSUF' => number_format($uf, FiscalRates::MONEY_DECIMALS, '.', ''),
            'vIBSMun' => number_format($mun, FiscalRates::MONEY_DECIMALS, '.', ''),
            'vIBS' => number_format($uf + $mun, FiscalRates::MONEY_DECIMALS, '.', ''),
            'vCBS' => number_format($cbs, FiscalRates::MONEY_DECIMALS, '.', ''),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $difal
     */
    private function icmsUfDestXml(?array $difal): string
    {
        if (! $difal || ! ($difal['applicable'] ?? false)) {
            return '';
        }

        return sprintf(
            '<ICMSUFDest><vBCUFDest>%s</vBCUFDest><pICMSUFDest>%s</pICMSUFDest><pICMSInter>%s</pICMSInter><pICMSInterPartilha>%s</pICMSInterPartilha><vICMSUFDest>%s</vICMSUFDest><vICMSUFRemet>%s</vICMSUFRemet><vBCFCPUFDest>%s</vBCFCPUFDest><vFCPUFDest>%s</vFCPUFDest></ICMSUFDest>',
            number_format((float) ($difal['base'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($difal['internal_rate'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($difal['interstate_rate'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($difal['pICMSInterPartilha'] ?? 100), 2, '.', ''),
            number_format((float) ($difal['vICMSUFDest'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($difal['vICMSUFRemet'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($difal['vBCFCPUFDest'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($difal['vFCPUFDest'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );
    }

    /**
     * @param  array<string, mixed>  $taxResult
     * @return array<string, mixed>
     */
    private function gLocBensMoveis(FiscalDocument $document, array $taxResult): array
    {
        $document = $document->commercialDocument;
        $document?->loadMissing(['items.product.assets']);
        $allLines = $taxResult['classified_lines'] ?? [];

        $itens = [];
        foreach ($document?->items ?? [] as $index => $item) {
            $line = $allLines[$index] ?? [];
            $type = LineType::fromAlias((string) ($line['type'] ?? 'rental'));
            if (! in_array($type, [LineType::RentalMovable, LineType::RentalRealty], true)) {
                continue;
            }
            $asset = $item->product?->assets?->first();
            $itens[] = [
                'ncm' => $line['ncm'] ?? $item->product?->ncm?->code,
                'descricao' => $line['description'] ?? $item->description ?? 'Bem locado',
                'quantidade' => (float) ($item->quantity ?? 1),
                'serie' => $asset?->serial_number ?? $asset?->tag ?? null,
                'patrimonio' => $asset?->tag ?? null,
                'uTrib' => 'UN',
            ];
        }

        if ($itens === []) {
            $itens = collect($allLines)
                ->filter(fn (array $line) => in_array(
                    LineType::fromAlias((string) ($line['type'] ?? ''))->value,
                    [LineType::RentalMovable->value, LineType::RentalRealty->value],
                    true,
                ))
                ->map(fn (array $line) => [
                    'ncm' => $line['ncm'] ?? null,
                    'descricao' => $line['description'] ?? 'Bem locado',
                    'quantidade' => 1,
                    'uTrib' => 'UN',
                ])->values()->all();
        }

        if ($itens === []) {
            return [];
        }

        $rentalLines = collect($allLines)->filter(fn (array $line) => in_array(
            LineType::fromAlias((string) ($line['type'] ?? ''))->value,
            [LineType::RentalMovable->value, LineType::RentalRealty->value],
            true,
        ));

        return [
            'indBemMovelUsado' => (int) $rentalLines->contains(fn (array $line) => ($line['used_asset'] ?? false)),
            'contrato' => $document?->number,
            'periodo' => $document?->competence_date?->toDateString(),
            'uTrib' => 'UN',
            'itens' => $itens,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function gLocacao(FiscalDocument $document): array
    {
        $commercial = $document->commercialDocument;

        return array_filter([
            'dVencOrig' => $document->due_date?->toDateString() ?? $document->competence_date?->toDateString(),
            'contrato' => $commercial?->number,
            'cCoprop' => $commercial?->coproperty_cib,
        ]);
    }

    /**
     * @param  array<string, mixed>  $reform
     */
    private function realtyReduction(array $reform): float
    {
        return $reform['class_trib'] === FiscalRates::CLASS_TRIB_REALTY_70 ? 70.0 : 0.0;
    }

    /**
     * @param  array<string, mixed>  $taxResult
     */
    private function infAdProd(FiscalDocument $document, array $taxResult): string
    {
        $goodsLine = collect($taxResult['classified_lines'] ?? [])
            ->first(fn (array $line) => ($line['type'] ?? '') === 'goods' || ($line['type'] ?? '') === 'sale');

        $fci = $goodsLine['fci'] ?? null;
        $cBenef = $goodsLine['tax_benefit_code'] ?? null;

        $parts = array_filter([
            $document->commercialDocument?->number,
            'CFOP '.($taxResult['cfop'] ?? ''),
            'cTribNac '.($taxResult['c_trib_nac'] ?? ''),
            $fci ? 'nFCI '.$fci : null,
            $cBenef ? 'cBenef '.$cBenef : null,
            'comp '.$document->issue_date?->toDateString(),
        ]);

        return implode(' | ', $parts);
    }

    /**
     * @param  array<string, mixed>|null  $fcp
     */
    private function fcpXml(?array $fcp): string
    {
        if (! $fcp || ($fcp['amount'] ?? 0) <= 0) {
            return '';
        }

        return sprintf(
            '<FCP><pFCP>%s</pFCP><vFCP>%s</vFCP></FCP>',
            number_format((float) ($fcp['rate'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($fcp['amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );
    }

    /**
     * @param  array<string, mixed>|null  $st
     */
    private function stXml(?array $st): string
    {
        if (! $st || ($st['amount'] ?? 0) <= 0) {
            return '';
        }

        return sprintf(
            '<ICMSST><vBCST>%s</vBCST><pICMSST>%s</pICMSST><vICMSST>%s</vICMSST><vFCPST>%s</vFCPST></ICMSST>',
            number_format((float) ($st['base'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($st['rate'] ?? 0), FiscalRates::ALIQ_DECIMALS, '.', ''),
            number_format((float) ($st['amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($st['fcp_st'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );
    }

    /**
     * @param  array<string, mixed>|null  $gCompraGov
     */
    private function gCompraGovXml(?array $gCompraGov): string
    {
        if (! $gCompraGov) {
            return '';
        }

        return sprintf(
            '<gCompraGov><tpEnteGov>%s</tpEnteGov><tpOperGov>%s</tpOperGov><vCBS>%s</vCBS><vIBSUF>%s</vIBSUF><vIBSMun>%s</vIBSMun></gCompraGov>',
            (int) ($gCompraGov['tp_ente_gov'] ?? 0),
            (int) ($gCompraGov['tp_oper_gov'] ?? 1),
            number_format((float) ($gCompraGov['cbs_amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($gCompraGov['ibs_state_amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
            number_format((float) ($gCompraGov['ibs_municipal_amount'] ?? 0), FiscalRates::MONEY_DECIMALS, '.', ''),
        );
    }
}
