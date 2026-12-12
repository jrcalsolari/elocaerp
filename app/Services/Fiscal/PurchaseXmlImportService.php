<?php

namespace App\Services\Fiscal;

use App\Support\Security\SecureXmlLoader;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use NFePHP\NFe\Common\Standardize;
use stdClass;

/**
 * Parse de XML NF-e de compra via SPED Standardize.
 */
class PurchaseXmlImportService
{
    public function __construct(
        private readonly FiscalXmlTaxExtractor $taxExtractor,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function parse(string $xmlContent): array
    {
        SecureXmlLoader::assertSafe($xmlContent);

        $standardize = new Standardize($xmlContent);
        $std = $standardize->toStd();
        $infNFe = $this->resolveInfNFe($std);

        $accessKey = $this->normalizeAccessKey(
            (string) ($infNFe->attributes->Id ?? $standardize->key ?? '')
        );

        if (strlen($accessKey) !== 44) {
            throw new InvalidArgumentException('Chave de acesso NF-e inválida ou ausente no XML.');
        }

        $emit = $infNFe->emit ?? new stdClass;
        $ide = $infNFe->ide ?? new stdClass;
        $icmsTot = $infNFe->total->ICMSTot ?? new stdClass;
        $items = $this->parseItems($infNFe);

        return [
            'access_key' => $accessKey,
            'nfe_number' => (string) ($ide->nNF ?? ''),
            'series' => (string) ($ide->serie ?? ''),
            'model' => (string) ($ide->mod ?? '55'),
            'nature' => (string) ($ide->natOp ?? ''),
            'fin_nfe' => (string) ($ide->finNFe ?? ''),
            'tp_nf' => (string) ($ide->tpNF ?? '1'),
            'issue_date' => $this->parseDate($ide->dhEmi ?? $ide->dEmi ?? null),
            'issuer' => $this->parsePartnerBlock($emit, 'emit'),
            'recipient' => $this->parsePartnerBlock($infNFe->dest ?? new stdClass, 'dest'),
            'carrier' => $this->parseCarrier($infNFe->transp ?? null),
            'items' => $items,
            'installments' => $this->parseInstallments($infNFe->cobr ?? null),
            'payment_methods' => $this->parsePaymentMethods($infNFe->pag ?? null),
            'icms_tot' => $this->taxExtractor->extractIcmsTot($icmsTot),
            'subtotal' => $this->float($icmsTot->vProd ?? 0),
            'freight_amount' => $this->float($icmsTot->vFrete ?? 0),
            'insurance_amount' => $this->float($icmsTot->vSeg ?? 0),
            'other_amount' => $this->float($icmsTot->vOutro ?? 0),
            'ii_amount' => $this->float($icmsTot->vII ?? 0),
            'ipi_amount' => $this->float($icmsTot->vIPI ?? 0),
            'discount' => $this->float($icmsTot->vDesc ?? 0),
            'tax_total' => $this->sumTaxTotal($icmsTot),
            'total' => $this->float($icmsTot->vNF ?? 0),
            'purchase_order_ref' => (string) ($infNFe->compra->xPed ?? ''),
            'referenced_access_keys' => $this->parseReferencedAccessKeys($ide),
            'protocol' => $this->parseProtocol($std),
            'xml_content' => $xmlContent,
        ];
    }

    private function resolveInfNFe(stdClass $std): stdClass
    {
        if (isset($std->infNFe)) {
            return $std->infNFe;
        }

        if (isset($std->NFe->infNFe)) {
            return $std->NFe->infNFe;
        }

        throw new InvalidArgumentException('XML não contém infNFe válido.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseItems(stdClass $infNFe): array
    {
        if (! isset($infNFe->det)) {
            return [];
        }

        $detList = is_array($infNFe->det) ? $infNFe->det : [$infNFe->det];
        $items = [];

        foreach ($detList as $det) {
            $prod = $det->prod ?? new stdClass;
            $imposto = $det->imposto ?? new stdClass;
            $icmsBlock = $imposto->ICMS ?? null;
            $icmsVariant = null;
            $cstIcms = null;

            if ($icmsBlock !== null) {
                foreach (get_object_vars($icmsBlock) as $variant => $block) {
                    if (is_object($block)) {
                        $icmsVariant = (string) $variant;
                        $cstIcms = (string) ($block->CST ?? $block->CSOSN ?? '');
                        break;
                    }
                }
            }

            $items[] = [
                'item_number' => (int) ($det->attributes->nItem ?? count($items) + 1),
                'supplier_code' => (string) ($prod->cProd ?? ''),
                'barcode' => (string) ($prod->cEAN ?? $prod->cBarra ?? ''),
                'description' => (string) ($prod->xProd ?? ''),
                'ncm' => (string) ($prod->NCM ?? ''),
                'cfop' => (string) ($prod->CFOP ?? ''),
                'unit' => (string) ($prod->uCom ?? ''),
                'quantity' => $this->float($prod->qCom ?? 0, 4),
                'unit_price' => $this->float($prod->vUnCom ?? 0),
                'total' => $this->float($prod->vProd ?? 0),
                'u_trib' => (string) ($prod->uTrib ?? $prod->uCom ?? ''),
                'q_trib' => $this->float($prod->qTrib ?? $prod->qCom ?? 0, 4),
                'purchase_order_line' => (string) ($prod->xPed ?? ''),
                'taxes' => $this->taxExtractor->extractFromItem($imposto),
                'cst_icms' => $cstIcms,
                'icms_variant' => $icmsVariant,
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function parsePartnerBlock(stdClass $block, string $role): array
    {
        $address = $block->enderEmit ?? $block->enderDest ?? null;

        return [
            'role' => $role,
            'document' => (string) ($block->CNPJ ?? $block->CPF ?? ''),
            'crt' => isset($block->CRT) ? (string) $block->CRT : null,
            'name' => (string) ($block->xNome ?? ''),
            'trade_name' => (string) ($block->xFant ?? $block->xNome ?? ''),
            'state_registration' => (string) ($block->IE ?? ''),
            'email' => (string) ($block->email ?? ''),
            'address' => $address ? [
                'street' => trim(((string) ($address->xLgr ?? '')).' '.((string) ($address->nro ?? ''))),
                'complement' => (string) ($address->xCpl ?? ''),
                'district' => (string) ($address->xBairro ?? ''),
                'city' => (string) ($address->xMun ?? ''),
                'state' => (string) ($address->UF ?? ''),
                'zip' => (string) ($address->CEP ?? ''),
            ] : [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseCarrier(?stdClass $transp): ?array
    {
        if ($transp === null || ! isset($transp->transporta)) {
            return null;
        }

        $t = $transp->transporta;

        return [
            'document' => (string) ($t->CNPJ ?? $t->CPF ?? ''),
            'name' => (string) ($t->xNome ?? ''),
            'state_registration' => (string) ($t->IE ?? ''),
            'address' => (string) ($t->xEnder ?? ''),
            'city' => (string) ($t->xMun ?? ''),
            'state' => (string) ($t->UF ?? ''),
            'freight_mode' => (string) ($transp->modFrete ?? ''),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    /**
     * @return list<string>
     */
    private function parseReferencedAccessKeys(stdClass $ide): array
    {
        if (! isset($ide->NFref)) {
            return [];
        }

        $refs = is_array($ide->NFref) ? $ide->NFref : [$ide->NFref];
        $keys = [];

        foreach ($refs as $ref) {
            if (! is_object($ref) || ! isset($ref->refNFe)) {
                continue;
            }

            $digits = $this->normalizeAccessKey((string) $ref->refNFe);

            if (strlen($digits) === 44) {
                $keys[] = $digits;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parsePaymentMethods(?stdClass $pag): array
    {
        if ($pag === null || ! isset($pag->detPag)) {
            return [];
        }

        $rows = is_array($pag->detPag) ? $pag->detPag : [$pag->detPag];
        $methods = [];

        foreach ($rows as $row) {
            $methods[] = [
                't_pag' => (string) ($row->tPag ?? '99'),
                'v_pag' => $this->float($row->vPag ?? 0),
                'ind_pag' => isset($row->indPag) ? (string) $row->indPag : null,
            ];
        }

        return $methods;
    }

    private function parseInstallments(?stdClass $cobr): array
    {
        if ($cobr === null || ! isset($cobr->dup)) {
            return [];
        }

        $duplicates = is_array($cobr->dup) ? $cobr->dup : [$cobr->dup];
        $installments = [];

        foreach ($duplicates as $dup) {
            $installments[] = [
                'number' => (string) ($dup->nDup ?? ''),
                'due_date' => $this->parseDate($dup->dVenc ?? null)?->toDateString(),
                'amount' => $this->float($dup->vDup ?? 0),
            ];
        }

        return $installments;
    }

    private function parseProtocol(stdClass $std): ?string
    {
        $prot = $std->protNFe->infProt->nProt
            ?? $std->nfeProc->protNFe->infProt->nProt
            ?? null;

        return $prot ? (string) $prot : null;
    }

    private function normalizeAccessKey(string $raw): string
    {
        $key = preg_replace('/\D/', '', $raw) ?? '';

        return strlen($key) > 44 ? substr($key, -44) : $key;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function sumTaxTotal(stdClass $icmsTot): float
    {
        if (isset($icmsTot->vTotTrib) && $this->float($icmsTot->vTotTrib) > 0) {
            return $this->float($icmsTot->vTotTrib);
        }

        return $this->float($icmsTot->vICMS ?? 0)
            + $this->float($icmsTot->vST ?? 0)
            + $this->float($icmsTot->vIPI ?? 0)
            + $this->float($icmsTot->vPIS ?? 0)
            + $this->float($icmsTot->vCOFINS ?? 0)
            + $this->float($icmsTot->vII ?? 0);
    }

    private function float(mixed $value, int $decimals = 2): float
    {
        return round((float) $value, $decimals);
    }
}
