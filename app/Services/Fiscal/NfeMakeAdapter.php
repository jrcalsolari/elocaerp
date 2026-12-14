<?php

namespace App\Services\Fiscal;

use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Enums\PaymentMethodType;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\PaymentMethod;
use App\Support\Brazilian\BrazilianDocumentValidator;
use App\Support\Fiscal\FiscalRates;
use App\Support\Fiscal\FiscalRounding;
use Illuminate\Support\Str;
use InvalidArgumentException;
use NFePHP\NFe\Make;

class NfeMakeAdapter
{
    /** @var array<string, int> */
    private const UF_CODES = [
        'AC' => 12, 'AL' => 27, 'AP' => 16, 'AM' => 13, 'BA' => 29,
        'CE' => 23, 'DF' => 53, 'ES' => 32, 'GO' => 52, 'MA' => 21,
        'MT' => 51, 'MS' => 50, 'MG' => 31, 'PA' => 15, 'PB' => 25,
        'PR' => 41, 'PE' => 26, 'PI' => 22, 'RJ' => 33, 'RN' => 24,
        'RS' => 43, 'RO' => 11, 'RR' => 14, 'SC' => 42, 'SP' => 35,
        'SE' => 28, 'TO' => 17,
    ];

    public function build(FiscalDocument $document): string
    {
        $document->loadMissing(['branch', 'partner.addresses', 'items.taxes', 'items.product', 'commercialDocument']);

        $branch = $document->branch;
        if (! $branch) {
            throw new InvalidArgumentException('Documento fiscal sem filial emissora.');
        }

        $type = $document->type;
        if (! in_array($type, [FiscalDocumentType::Nfe, FiscalDocumentType::Nfce], true)) {
            throw new InvalidArgumentException('NfeMakeAdapter suporta apenas NF-e e NFC-e.');
        }

        $mod = $type === FiscalDocumentType::Nfce ? '65' : '55';
        $taxSnapshot = $document->tax_snapshot ?? [];
        $address = $branch->address ?? [];
        $uf = strtoupper((string) ($address['state'] ?? 'SP'));
        $cUf = self::UF_CODES[$uf] ?? 35;
        $tpAmb = ($branch->fiscal_environment ?? 'homologation') === 'production' ? 1 : 2;
        $isNfce = $mod === '65';
        $indPres = $isNfce ? 1 : (int) ($taxSnapshot['ind_pres'] ?? 9);
        $partner = $document->partner;
        $indIeDest = (int) ($partner?->ind_ie_dest ?? 9);
        $indFinal = (int) ($partner?->ind_final ?? ($isNfce ? 1 : 0));
        if ($indIeDest === 9) {
            $indFinal = 1;
        }

        $make = new Make(10);
        $make->taginfNFe((object) ['versao' => config('fiscal.versao', '4.00')]);

        $destAddress = $partner?->addresses()->where('is_primary', true)->first()
            ?? $partner?->addresses()->first();
        if (! $isNfce && $partner && ! $this->addressIsUsable($destAddress)) {
            throw new InvalidArgumentException('A NF-e precisa do endereço completo do destinatário (logradouro, número, bairro, município, UF, CEP e IBGE).');
        }
        $destUf = strtoupper((string) ($destAddress?->state ?? ''));
        if ($destUf === '') {
            $destUf = $uf;
        }
        $idDest = $destUf !== $uf ? 2 : 1;

        $make->tagide((object) [
            'cUF' => $cUf,
            'natOp' => $this->natOp($document, $taxSnapshot),
            'mod' => $mod,
            'serie' => (int) ($document->series ?? 1),
            'nNF' => (int) ($document->number ?? 1),
            'dhEmi' => now()->format('Y-m-d\TH:i:sP'),
            'tpNF' => 1,
            'idDest' => $idDest,
            'cMunFG' => preg_replace('/\D/', '', (string) ($branch->ibge_code ?? '3550308')),
            'tpImp' => $isNfce ? 4 : 1,
            'tpEmis' => 1,
            'tpAmb' => $tpAmb,
            'finNFe' => (int) ($document->fin_nfe ?? 1),
            'indFinal' => $indFinal,
            'indPres' => $indPres,
            'indIntermed' => in_array($indPres, [1, 2, 3, 4, 9], true)
                ? (int) ($taxSnapshot['ind_intermed'] ?? 0)
                : null,
            'procEmi' => 0,
            'verProc' => config('fiscal.ver_aplic', 'GestaoHub/1.0'),
        ]);

        $make->tagemit((object) [
            'CNPJ' => preg_replace('/\D/', '', (string) $branch->document_digits),
            'xNome' => $branch->name,
            'xFant' => $branch->trade_name ?: $branch->name,
            'IE' => $this->formatIe($branch->state_registration),
            'IM' => $branch->municipal_registration,
            'CNAE' => preg_replace('/\D/', '', (string) ($branch->cnae ?? '')),
            'CRT' => (int) ($branch->crt ?? 3),
        ]);

        if (blank($address['street'] ?? null) || blank($branch->ibge_code)) {
            throw new InvalidArgumentException('A filial emissora precisa de logradouro e código IBGE.');
        }

        $make->tagenderEmit((object) [
            'xLgr' => $address['street'],
            'nro' => $address['number'] ?? 'S/N',
            'xCpl' => $address['complement'] ?? null,
            'xBairro' => $address['neighborhood'] ?? 'CENTRO',
            'cMun' => preg_replace('/\D/', '', (string) $branch->ibge_code),
            'xMun' => $address['city'] ?? 'SAO PAULO',
            'UF' => $uf,
            'CEP' => preg_replace('/\D/', '', (string) ($address['zip_code'] ?? '00000000')),
            'cPais' => '1058',
            'xPais' => 'Brasil',
            'fone' => preg_replace('/\D/', '', (string) ($branch->phone ?? '')),
        ]);

        if (! $isNfce && $partner) {
            $this->tagDest($make, $partner, $destAddress, $tpAmb);
        } elseif ($isNfce && $partner && filled($partner->document_digits)) {
            $this->tagDest($make, $partner, $destAddress, $tpAmb, true);
        }

        $itemIndex = 0;
        $icmsBase = 0.0;
        $icmsAmount = 0.0;
        $pisAmount = 0.0;
        $cofinsAmount = 0.0;
        $ibsBase = 0.0;
        $ibsUfAmount = 0.0;
        $ibsMunAmount = 0.0;
        $cbsAmount = 0.0;
        $fcpAmount = 0.0;
        foreach ($document->items as $item) {
            $itemIndex++;
            $ncm = preg_replace('/\D/', '', (string) ($item->ncm ?? '')) ?? '';
            $cfop = (string) ($item->cfop ?: ($taxSnapshot['cfop'] ?? ''));
            $this->assertItemFiscalIdentity($item->description ?: (string) $itemIndex, $ncm, $cfop, $uf, $destUf);
            $vProd = number_format((float) $item->total, 2, '.', '');
            $cBenef = strtoupper(trim((string) ($item->product?->tax_benefit_code ?? '')));
            if ($cBenef === 'SEM CBENEF') {
                $cBenef = '';
            }

            $crt = (int) ($branch->crt ?? 3);
            $sku = trim((string) ($item->product?->sku ?? ''));
            $make->tagprod((object) array_filter([
                'item' => $itemIndex,
                'cProd' => $sku !== '' ? mb_substr($sku, 0, 60) : (string) ($item->product_id ?? $itemIndex),
                'cEAN' => 'SEM GTIN',
                'xProd' => $item->description ?? 'PRODUTO',
                'NCM' => $ncm,
                'cBenef' => $cBenef !== '' ? $cBenef : null,
                'CFOP' => $cfop,
                'uCom' => 'UN',
                'qCom' => number_format((float) $item->quantity, 4, '.', ''),
                'vUnCom' => number_format((float) $item->unit_price, 10, '.', ''),
                'vProd' => $vProd,
                'cEANTrib' => 'SEM GTIN',
                'uTrib' => $item->u_trib ?? 'UN',
                'qTrib' => number_format((float) ($item->q_trib ?? $item->quantity), 4, '.', ''),
                'vUnTrib' => number_format((float) $item->unit_price, 10, '.', ''),
                'indTot' => 1,
            ], fn ($value) => $value !== null));

            $make->tagimposto((object) ['item' => $itemIndex]);
            $legacyTotals = $this->tagLegacyTaxes($make, $itemIndex, $crt, (float) $item->total, $taxSnapshot, $cBenef);
            $icmsBase += $legacyTotals['vBC'];
            $icmsAmount += $legacyTotals['vICMS'];
            $pisAmount += $legacyTotals['vPIS'];
            $cofinsAmount += $legacyTotals['vCOFINS'];
            $fcpAmount += $legacyTotals['vFCP'];
            $reformItem = $this->tagIbsCbs($make, $itemIndex, $item, $taxSnapshot, $legacyTotals);
            $ibsBase += $reformItem['v_bc'];
            $ibsUfAmount += $reformItem['v_ibs_uf'];
            $ibsMunAmount += $reformItem['v_ibs_mun'];
            $cbsAmount += $reformItem['v_cbs'];
        }

        $total = (float) $document->total ?: (float) $document->gross_amount;
        $make->tagICMSTot((object) [
            'vBC' => number_format($icmsBase, 2, '.', ''),
            'vICMS' => number_format($icmsAmount, 2, '.', ''),
            'vICMSDeson' => 0,
            'vFCP' => number_format($fcpAmount, 2, '.', ''),
            'vBCST' => 0,
            'vST' => 0,
            'vFCPST' => 0,
            'vFCPSTRet' => 0,
            'vProd' => number_format($total, 2, '.', ''),
            'vFrete' => 0,
            'vSeg' => 0,
            'vDesc' => 0,
            'vII' => 0,
            'vIPI' => 0,
            'vIPIDevol' => 0,
            'vPIS' => number_format($pisAmount, 2, '.', ''),
            'vCOFINS' => number_format($cofinsAmount, 2, '.', ''),
            'vOutro' => 0,
            'vNF' => number_format($total, 2, '.', ''),
        ]);

        $reform = $taxSnapshot['reform'] ?? [];
        if (($reform['cst'] ?? null) || ($itemIndex > 0)) {
            $make->tagIBSCBSTot((object) [
                'vBCIBSCBS' => number_format($ibsBase, 2, '.', ''),
                'gIBSUF_vIBSUF' => number_format($ibsUfAmount, 2, '.', ''),
                'gIBSMun_vIBSMun' => number_format($ibsMunAmount, 2, '.', ''),
                'gIBS_vIBS' => number_format($ibsUfAmount + $ibsMunAmount, 2, '.', ''),
                'gCBS_vCBS' => number_format($cbsAmount, 2, '.', ''),
                'vCBS' => number_format($cbsAmount, 2, '.', ''),
            ]);
        }

        $make->tagtransp((object) ['modFrete' => 9]);
        $this->tagPayment($make, $document, $total, $isNfce);

        $infRespTec = $branch->inf_resp_tec ?? null;
        if (is_array($infRespTec) && filled($infRespTec['CNPJ'] ?? null)) {
            $make->taginfRespTec((object) [
                'CNPJ' => preg_replace('/\D/', '', (string) $infRespTec['CNPJ']),
                'xContato' => $infRespTec['xContato'] ?? 'Suporte',
                'email' => $infRespTec['email'] ?? 'suporte@gestaohub.local',
                'fone' => preg_replace('/\D/', '', (string) ($infRespTec['fone'] ?? '0000000000')),
            ]);
        }

        $xml = $make->getXML();
        $errors = $make->getErrors();
        if ($errors !== []) {
            throw new InvalidArgumentException('Erro ao montar NF-e: '.implode('; ', $errors));
        }

        return $xml;
    }

    /**
     * QA2-COM-058: grupos `cobr` (fatura + duplicatas) e `pag` a partir dos títulos a receber do documento de origem.
     * Venda parcelada ou com vencimento futuro sai a prazo (`indPag` 1) com uma `dup` por parcela; o `detPag` leva a
     * forma de pagamento (boleto = 15, PIX = 17, …) e o valor total da nota. Sem títulos nem forma de pagamento,
     * a NF-e segue "sem pagamento" (90), e a NFC-e segue em dinheiro.
     */
    private function tagPayment(Make $make, FiscalDocument $document, float $total, bool $isNfce): void
    {
        $vNf = number_format($total, 2, '.', '');
        $commercial = $document->commercialDocument;

        if ($isNfce && $this->tagNfceReceivedPayments($make, $commercial?->metadata ?? [], $total)) {
            return;
        }
        $titles = $commercial === null ? collect() : FinancialTitle::query()
            ->with('paymentMethod')
            ->where('commercial_document_id', $commercial->id)
            ->where('type', FinancialTitleType::Receivable->value)
            ->where('status', '!=', 'cancelled')
            ->orderBy('installment')
            ->orderBy('due_date')
            ->get();

        $paymentMethod = $titles->first(fn (FinancialTitle $title) => $title->paymentMethod !== null)?->paymentMethod
            ?? $this->originPaymentMethod($commercial?->metadata ?? []);

        if ($paymentMethod === null && $titles->isEmpty()) {
            $make->tagpag((object) []);
            $make->tagdetPag((object) [
                'indPag' => 0,
                'tPag' => $isNfce ? '01' : '90',
                'vPag' => $isNfce ? $vNf : 0,
            ]);

            return;
        }

        $today = now()->startOfDay();
        $onCredit = $titles->count() > 1
            || $titles->contains(fn (FinancialTitle $title) => $title->due_date !== null && $title->due_date->copy()->startOfDay()->gt($today));

        if (! $isNfce && $onCredit) {
            $duplicates = round((float) $titles->sum(fn (FinancialTitle $title) => (float) $title->amount), 2);
            $make->tagfat((object) [
                'nFat' => mb_substr((string) ($commercial?->number ?: $document->number), 0, 60),
                'vOrig' => number_format($duplicates, 2, '.', ''),
                'vDesc' => '0.00',
                'vLiq' => number_format($duplicates, 2, '.', ''),
            ]);

            foreach ($titles->values() as $index => $title) {
                // SEFAZ: nDup sequencial com 3 dígitos e vencimento não anterior à emissão.
                $dueDate = $title->due_date !== null && $title->due_date->copy()->startOfDay()->gt($today) ? $title->due_date : $today;
                $make->tagdup((object) [
                    'nDup' => str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'dVenc' => $dueDate->format('Y-m-d'),
                    'vDup' => number_format((float) $title->amount, 2, '.', ''),
                ]);
            }
        }

        $tPag = $this->paymentCode($paymentMethod);
        $make->tagpag((object) []);
        $make->tagdetPag((object) array_filter([
            'indPag' => $onCredit ? 1 : 0,
            'tPag' => $tPag,
            'xPag' => $tPag === '99' ? mb_substr((string) ($paymentMethod?->name ?: 'Outros'), 0, 60) : null,
            'vPag' => $vNf,
            // Cartão sem integração com o emissor (tpIntegra 2): grupo `card` obrigatório para tPag 03/04.
            'tpIntegra' => in_array($tPag, ['03', '04'], true) ? 2 : null,
        ], fn ($value) => $value !== null));
    }

    /**
     * QA2-COM-076: a NFC-e do PDV é emitida antes de os títulos existirem; o grupo `pag` sai do pagamento gravado
     * na venda: um `detPag` por forma (`vPag` = valor recebido) e o troco em `vTroco` (Σ vPag − vTroco = vNF).
     * Sem pagamento gravado, ou se ele não cobre o total, segue o caminho dos títulos.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function tagNfceReceivedPayments(Make $make, array $metadata, float $total): bool
    {
        $payments = collect($metadata['payments'] ?? [])
            ->filter(fn ($payment) => is_array($payment) && (float) ($payment['amount'] ?? 0) > 0)
            ->map(fn (array $payment) => [
                'name' => (string) ($payment['payment_method'] ?? ''),
                'method' => null,
                'amount' => round((float) $payment['amount'], 2),
            ])
            ->values();

        if ($payments->isEmpty()) {
            $name = $metadata['payment_method'] ?? null;
            $method = $this->originPaymentMethod($metadata);

            if (! filled($name) && $method === null) {
                return false;
            }

            $payments = collect([[
                'name' => (string) ($name ?: $method?->name),
                'method' => $method,
                'amount' => round((float) ($metadata['received_amount'] ?? $total), 2),
            ]]);
        }

        $received = round((float) $payments->sum('amount'), 2);

        if ($received + 0.009 < round($total, 2)) {
            return false;
        }

        $change = round($received - $total, 2);
        $indPag = ($metadata['payment_terms'] ?? 'cash') === 'installments' ? 1 : 0;

        $make->tagpag((object) ($change > 0.009 ? ['vTroco' => number_format($change, 2, '.', '')] : []));

        foreach ($payments as $payment) {
            $method = $payment['method'] ?? (filled($payment['name'])
                ? PaymentMethod::query()->where('name', $payment['name'])->first()
                : null);
            $tPag = $this->paymentCode($method, $payment['name']);

            $make->tagdetPag((object) array_filter([
                'indPag' => $indPag,
                'tPag' => $tPag,
                'xPag' => $tPag === '99' ? mb_substr($payment['name'] ?: ($method?->name ?: 'Outros'), 0, 60) : null,
                'vPag' => number_format((float) $payment['amount'], 2, '.', ''),
                // Cartão sem integração com o emissor (tpIntegra 2): grupo `card` obrigatório para tPag 03/04.
                'tpIntegra' => in_array($tPag, ['03', '04'], true) ? 2 : null,
            ], fn ($value) => $value !== null));
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function originPaymentMethod(array $metadata): ?PaymentMethod
    {
        $id = $metadata['payment_method_id'] ?? null;

        return filled($id) ? PaymentMethod::query()->find($id) : null;
    }

    /**
     * Tabela tPag da NF-e 4.00 a partir do tipo da forma de pagamento. O tipo não separa crédito de débito nem
     * identifica cheque, crédito loja ou vales (ficam em "Outro"): o nome da forma refina o código (QA2-COM-076).
     */
    private function paymentCode(?PaymentMethod $paymentMethod, ?string $name = null): string
    {
        $type = $paymentMethod?->type instanceof PaymentMethodType
            ? $paymentMethod->type
            : PaymentMethodType::tryFrom((string) $paymentMethod?->type);
        $normalizedName = Str::lower(Str::ascii((string) ($paymentMethod?->name ?: $name)));
        $byName = $this->paymentCodeByName($normalizedName);

        return match ($type) {
            PaymentMethodType::Cash => '01',
            PaymentMethodType::Card => str_contains($normalizedName, 'debito') ? '04' : '03',
            PaymentMethodType::BankSlip => '15',
            PaymentMethodType::Pix => '17',
            PaymentMethodType::Transfer => '18',
            PaymentMethodType::Other => $byName ?? '99',
            null => $byName ?? ($normalizedName !== '' ? '99' : '90'),
        };
    }

    private function paymentCodeByName(string $normalizedName): ?string
    {
        if ($normalizedName === '') {
            return null;
        }

        $codes = [
            'cheque' => '02',
            'cartao de debito' => '04',
            'debito' => '04',
            'cartao' => '03',
            'credito loja' => '05',
            'crediario' => '05',
            'vale alimentacao' => '10',
            'vale refeicao' => '11',
            'vale presente' => '12',
            'vale combustivel' => '13',
            'boleto' => '15',
            'deposito' => '16',
            'pix' => '17',
            'transferencia' => '18',
            'dinheiro' => '01',
        ];

        foreach ($codes as $needle => $code) {
            if (str_contains($normalizedName, $needle)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * NFC-e sem CPF/CNPJ válido sai como consumidor não identificado.
     * Documento preenchido e inválido em cliente nomeado interrompe antes da SEFAZ.
     */
    private function shouldIdentifyNfceDest(Partner $partner, string $doc): bool
    {
        if (BrazilianDocumentValidator::isValid($doc)) {
            return true;
        }

        if ($doc === '' || $this->isAnonymousConsumer($partner, $doc)) {
            return false;
        }

        throw new InvalidArgumentException('CPF/CNPJ do destinatário inválido. Corrija o cadastro do cliente antes de emitir a NFC-e.');
    }

    private function isAnonymousConsumer(Partner $partner, string $doc): bool
    {
        $name = mb_strtoupper(trim((string) $partner->name));

        if (in_array($name, ['AO CONSUMIDOR', 'CONSUMIDOR FINAL', 'CONSUMIDOR'], true)) {
            return true;
        }

        return $doc !== '' && preg_match('/^(\d)\1+$/', $doc) === 1;
    }

    /**
     * @param  PartnerAddress|null  $destAddress
     */
    private function tagDest(Make $make, Partner $partner, $destAddress, int $tpAmb, bool $optional = false): void
    {
        $doc = preg_replace('/\D/', '', (string) ($partner->document_digits ?? '')) ?? '';

        if ($optional && ! $this->shouldIdentifyNfceDest($partner, $doc)) {
            return;
        }

        $isCpf = strlen($doc) === 11;

        $dest = (object) [
            'xNome' => $partner->name ?? 'CONSUMIDOR',
            'indIEDest' => (int) ($partner->ind_ie_dest ?? 9),
            'email' => $partner->email,
        ];

        if ($isCpf) {
            $dest->CPF = $doc;
        } elseif ($doc) {
            $dest->CNPJ = $doc;
        } elseif (! $optional) {
            throw new InvalidArgumentException('Tomador sem documento para NF-e.');
        } else {
            return;
        }

        if ($tpAmb === 2) {
            $dest->xNome = 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';
        }

        $make->tagdest($dest);
        if (! $optional && ! $this->addressIsUsable($destAddress)) {
            throw new InvalidArgumentException('A NF-e precisa do endereço completo do destinatário (logradouro, número, bairro, município, UF, CEP e IBGE).');
        }

        $make->tagenderDest((object) [
            'xLgr' => $destAddress?->street ?? 'RUA NAO INFORMADA',
            'nro' => $destAddress?->number ?? 'S/N',
            'xBairro' => $destAddress?->neighborhood ?? 'CENTRO',
            'cMun' => preg_replace('/\D/', '', (string) ($destAddress?->ibge_code ?? '3550308')) ?: '3550308',
            'xMun' => $destAddress?->city ?? 'SAO PAULO',
            'UF' => strtoupper((string) ($destAddress?->state ?? 'SP')) ?: 'SP',
            'CEP' => preg_replace('/\D/', '', (string) ($destAddress?->zip_code ?? '00000000')) ?: '00000000',
            'cPais' => '1058',
            'xPais' => 'Brasil',
        ]);
    }

    /**
     * @param  array<string, mixed>  $taxSnapshot
     * @return array{vBC: float, vICMS: float, vPIS: float, vCOFINS: float, vFCP: float, vICMSUFDest: float, vFCPUFDest: float}
     */
    private function tagLegacyTaxes(Make $make, int $item, int $crt, float $vProd, array $taxSnapshot, string $cBenef = ''): array
    {
        $legacy = $taxSnapshot['legacy'] ?? [];
        $icms = $legacy['icms']['goods'] ?? [];
        $pis = $legacy['pis'] ?? [];
        $cofins = $legacy['cofins'] ?? [];
        $gross = (float) ($taxSnapshot['gross_amount'] ?? $vProd);
        $share = $gross > 0 ? $vProd / $gross : 1;
        $totals = [
            'vBC' => 0.0,
            'vICMS' => 0.0,
            'vPIS' => 0.0,
            'vCOFINS' => 0.0,
            'vFCP' => 0.0,
            'vICMSUFDest' => 0.0,
            'vFCPUFDest' => 0.0,
        ];

        if (in_array($crt, [1, 4], true)) {
            $make->tagICMSSN((object) [
                'item' => $item,
                'orig' => (int) ($icms['origin'] ?? 0),
                'CSOSN' => '102',
            ]);
        } else {
            $totals = array_merge($totals, $this->tagIcmsCst($make, $item, $icms, $vProd, $share, $cBenef));
            $dest = $this->tagIcmsUfDest($make, $item, $icms, $vProd, $share);
            $totals['vICMSUFDest'] = $dest['vICMSUFDest'];
            $totals['vFCPUFDest'] = $dest['vFCPUFDest'];
        }

        $pisCst = str_pad((string) ($pis['cst'] ?? '07'), 2, '0', STR_PAD_LEFT);
        $pisValue = round((float) ($pis['amount'] ?? 0) * $share, 2);
        $make->tagPIS((object) $this->contributionStd($item, $pisCst, $vProd, (float) ($pis['rate'] ?? 0), $pisValue, 'PIS'));
        $totals['vPIS'] = in_array($pisCst, ['04', '05', '06', '07', '08', '09'], true) ? 0.0 : $pisValue;

        $cofinsCst = str_pad((string) ($cofins['cst'] ?? '07'), 2, '0', STR_PAD_LEFT);
        $cofinsValue = round((float) ($cofins['amount'] ?? 0) * $share, 2);
        $make->tagCOFINS((object) $this->contributionStd($item, $cofinsCst, $vProd, (float) ($cofins['rate'] ?? 0), $cofinsValue, 'COFINS'));
        $totals['vCOFINS'] = in_array($cofinsCst, ['04', '05', '06', '07', '08', '09'], true) ? 0.0 : $cofinsValue;

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $icms
     * @return array{vBC: float, vICMS: float, vFCP: float}
     */
    private function tagIcmsCst(Make $make, int $item, array $icms, float $vProd, float $share, string $cBenef): array
    {
        $cst = str_pad((string) ($icms['cst'] ?? '00'), 2, '0', STR_PAD_LEFT);
        $origin = (int) ($icms['origin'] ?? 0);
        $std = ['item' => $item, 'orig' => $origin, 'CST' => $cst];
        if ($cBenef !== '') {
            $std['cBenef'] = $cBenef;
        }

        if (in_array($cst, ['40', '41', '50'], true)) {
            $make->tagICMS((object) $std);

            return ['vBC' => 0.0, 'vICMS' => 0.0, 'vFCP' => 0.0];
        }

        if ($cst === '60') {
            throw new InvalidArgumentException('CST 60 (ICMS retido por substituição) não está parametrizado para esta NF-e.');
        }

        $base = round((float) ($icms['base'] ?? $vProd) * $share, 2);
        $rate = (float) ($icms['rate'] ?? 0);
        $amount = array_key_exists('amount', $icms)
            ? round((float) $icms['amount'] * $share, 2)
            : round($base * $rate / 100, 2);

        if ($cst !== '30') {
            $std['modBC'] = 3;
            $std['vBC'] = number_format($base, 2, '.', '');
            $std['pICMS'] = number_format($rate, 4, '.', '');
            $std['vICMS'] = number_format($amount, 2, '.', '');
            if (in_array($cst, ['20', '70'], true)) {
                $std['pRedBC'] = number_format((float) ($icms['bc_reduction_percent'] ?? 0), 4, '.', '');
            }
        }

        $st = $icms['st'] ?? [];
        if (in_array($cst, ['10', '30', '70'], true)) {
            $stBase = round((float) ($st['base'] ?? 0) * $share, 2);
            $stAmount = round((float) ($st['amount'] ?? 0) * $share, 2);
            if ($stBase <= 0 || (float) ($st['rate'] ?? 0) <= 0) {
                throw new InvalidArgumentException('CST '.$cst.' exige MVA e alíquota de ICMS-ST no grupo tributário.');
            }
            $std['modBCST'] = 4;
            $std['pMVAST'] = number_format((float) ($st['mva'] ?? 0), 4, '.', '');
            $std['vBCST'] = number_format($stBase, 2, '.', '');
            $std['pICMSST'] = number_format((float) ($st['rate'] ?? 0), 4, '.', '');
            $std['vICMSST'] = number_format($stAmount, 2, '.', '');
        }

        $fcpAmount = 0.0;
        $fcp = $icms['fcp'] ?? [];
        if ($cst !== '30') {
            $fcpAmount = round((float) ($fcp['amount'] ?? 0) * $share, 2);
            if ($fcpAmount > 0) {
                $std['vBCFCP'] = number_format($base, 2, '.', '');
                $std['pFCP'] = number_format((float) ($fcp['rate'] ?? 0), 4, '.', '');
                $std['vFCP'] = number_format($fcpAmount, 2, '.', '');
            }
        }

        $make->tagICMS((object) $std);

        return ['vBC' => $base, 'vICMS' => $amount, 'vFCP' => $fcpAmount];
    }

    /**
     * DIFAL e FCP da UF de destino entram na base do IBS/CBS só quando o item os informa.
     *
     * @param  array<string, mixed>  $icms
     * @return array{vICMSUFDest: float, vFCPUFDest: float}
     */
    private function tagIcmsUfDest(Make $make, int $item, array $icms, float $vProd, float $share): array
    {
        $difal = $icms['difal'] ?? [];
        $vDest = round((float) ($difal['vICMSUFDest'] ?? 0) * $share, 2);
        $vFcpDest = round((float) ($difal['vFCPUFDest'] ?? 0) * $share, 2);
        if ($vDest <= 0 && $vFcpDest <= 0) {
            return ['vICMSUFDest' => 0.0, 'vFCPUFDest' => 0.0];
        }

        $make->tagICMSUFDest((object) [
            'item' => $item,
            'vBCUFDest' => number_format(round((float) ($difal['base'] ?? $vProd) * $share, 2), 2, '.', ''),
            'vBCFCPUFDest' => $vFcpDest > 0
                ? number_format(round((float) ($difal['vBCFCPUFDest'] ?? 0) * $share, 2), 2, '.', '')
                : null,
            'pFCPUFDest' => $vFcpDest > 0 ? number_format((float) ($difal['pFCPUFDest'] ?? 0), 4, '.', '') : null,
            'pICMSUFDest' => number_format((float) ($difal['internal_rate'] ?? 0), 4, '.', ''),
            'pICMSInter' => number_format((float) ($difal['interstate_rate'] ?? 0), 2, '.', ''),
            'pICMSInterPart' => 100,
            'vFCPUFDest' => number_format($vFcpDest, 2, '.', ''),
            'vICMSUFDest' => number_format($vDest, 2, '.', ''),
            'vICMSUFRemet' => number_format(round((float) ($difal['vICMSUFRemet'] ?? 0) * $share, 2), 2, '.', ''),
        ]);

        return ['vICMSUFDest' => $vDest, 'vFCPUFDest' => $vFcpDest];
    }

    /**
     * CST 04 a 09 não levam base nem alíquota. Os demais levam.
     *
     * @return array<string, mixed>
     */
    private function contributionStd(int $item, string $cst, float $base, float $rate, float $amount, string $tax): array
    {
        $std = ['item' => $item, 'CST' => $cst];
        if (in_array($cst, ['04', '05', '06', '07', '08', '09'], true)) {
            return $std;
        }

        $rateKey = $tax === 'COFINS' ? 'pCOFINS' : 'pPIS';
        $valueKey = $tax === 'COFINS' ? 'vCOFINS' : 'vPIS';
        $std['vBC'] = number_format($base, 2, '.', '');
        $std[$rateKey] = number_format($rate, 4, '.', '');
        $std[$valueKey] = number_format($amount, 2, '.', '');

        return $std;
    }

    private function addressIsUsable(?PartnerAddress $address): bool
    {
        return $address !== null
            && filled($address->street)
            && filled($address->number)
            && filled($address->neighborhood)
            && filled($address->city)
            && filled($address->state)
            && filled($address->zip_code)
            && filled($address->ibge_code);
    }

    private function assertItemFiscalIdentity(string $label, string $ncm, string $cfop, string $emitUf, string $destUf): void
    {
        if (strlen($ncm) !== 8) {
            throw new InvalidArgumentException('NCM inválido no item "'.$label.'". Informe 8 dígitos.');
        }

        if (! preg_match('/^\d{4}$/', $cfop)) {
            throw new InvalidArgumentException('CFOP ausente no item "'.$label.'".');
        }

        if ($emitUf === '' || $destUf === '') {
            return;
        }

        $internal = $destUf === $emitUf;
        if ($internal && in_array($cfop[0], ['6', '7'], true)) {
            throw new InvalidArgumentException("CFOP {$cfop} é interestadual, mas o destinatário também é de {$emitUf}.");
        }

        if (! $internal && $cfop[0] === '5') {
            throw new InvalidArgumentException("CFOP {$cfop} é interno, mas o destinatário é de {$destUf}.");
        }
    }

    /**
     * Base do item (NT 2025.002, UB16-10): vProd menos ICMS, PIS, COFINS, FCP e DIFAL
     * que o próprio item informa. vCBS e vIBS são vBC × alíquota (UB67-10).
     *
     * @param  array<string, mixed>  $taxSnapshot
     * @param  array{vICMS: float, vPIS: float, vCOFINS: float, vFCP: float, vICMSUFDest: float, vFCPUFDest: float}  $written
     * @return array{v_bc: float, v_cbs: float, v_ibs_uf: float, v_ibs_mun: float}
     */
    private function tagIbsCbs(Make $make, int $item, mixed $fiscalItem, array $taxSnapshot, array $written): array
    {
        $reform = $taxSnapshot['reform'] ?? [];
        $cst = $fiscalItem->cst_ibs ?? $reform['cst'] ?? FiscalRates::CST_IBS_INTEGRAL;
        $classTrib = $fiscalItem->class_trib ?? $reform['class_trib'] ?? FiscalRates::CLASS_TRIB_INTEGRAL;
        $vProd = (float) ($fiscalItem->total ?? 0);

        $vBc = FiscalRounding::money(max(0,
            $vProd
            - (float) ($written['vICMS'] ?? 0)
            - (float) ($written['vPIS'] ?? 0)
            - (float) ($written['vCOFINS'] ?? 0)
            - (float) ($written['vFCP'] ?? 0)
            - (float) ($written['vICMSUFDest'] ?? 0)
            - (float) ($written['vFCPUFDest'] ?? 0)
        ));

        $ibsState = $reform['ibs_state'] ?? [];
        $ibsMun = $reform['ibs_municipal'] ?? [];
        $cbs = $reform['cbs'] ?? [];
        $pUf = round((float) ($ibsState['rate'] ?? 0), 4);
        $pMun = round((float) ($ibsMun['rate'] ?? 0), 4);
        $pCbs = round((float) ($cbs['rate'] ?? 0), 4);
        $vUf = FiscalRounding::money($vBc * $pUf / 100);
        $vMun = FiscalRounding::money($vBc * $pMun / 100);
        $vCbs = FiscalRounding::money($vBc * $pCbs / 100);

        $make->tagIBSCBS((object) [
            'item' => $item,
            'CST' => $cst,
            'cClassTrib' => $classTrib,
            'vBC' => number_format($vBc, 2, '.', ''),
            'gIBSUF_pIBSUF' => number_format($pUf, 4, '.', ''),
            'gIBSUF_vIBSUF' => number_format($vUf, 2, '.', ''),
            'gIBSMun_pIBSMun' => number_format($pMun, 4, '.', ''),
            'gIBSMun_vIBSMun' => number_format($vMun, 2, '.', ''),
            'gCBS_pCBS' => number_format($pCbs, 4, '.', ''),
            'gCBS_vCBS' => number_format($vCbs, 2, '.', ''),
        ]);

        return [
            'v_bc' => $vBc,
            'v_cbs' => $vCbs,
            'v_ibs_uf' => $vUf,
            'v_ibs_mun' => $vMun,
        ];
    }

    /**
     * @param  array<string, mixed>  $taxSnapshot
     */
    private function natOp(FiscalDocument $document, array $taxSnapshot): string
    {
        $cfop = $taxSnapshot['cfop'] ?? '5102';

        return match (true) {
            str_starts_with((string) $cfop, '59') => 'REMESSA PARA LOCACAO',
            str_starts_with((string) $cfop, '69') => 'RETORNO DE LOCACAO',
            $document->type === FiscalDocumentType::Nfce => 'VENDA CONSUMIDOR',
            default => 'VENDA DE MERCADORIA',
        };
    }

    private function formatIe(?string $ie): string
    {
        if (blank($ie)) {
            return 'ISENTO';
        }

        if (strtoupper(trim($ie)) === 'ISENTO') {
            return 'ISENTO';
        }

        return preg_replace('/\D/', '', $ie) ?: 'ISENTO';
    }
}
