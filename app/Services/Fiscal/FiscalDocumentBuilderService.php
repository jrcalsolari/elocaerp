<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Enums\LineType;
use App\Models\BillingCycle;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentItem;
use App\Models\FiscalDocumentTax;
use App\Models\Partner;
use App\Support\Fiscal\FiscalRates;
use App\Support\Fiscal\FiscalRounding;

class FiscalDocumentBuilderService
{
    public function __construct(
        private readonly TaxEngineService $taxEngine,
        private readonly ReformXmlBuilder $xmlBuilder,
        private readonly UbTotalsValidator $ubTotalsValidator,
    ) {}

    /**
     * @param  array<string, mixed>  $taxResult
     */
    public function buildNfseFromBillingDocument(FiscalDocument $billingDocument, array $taxResult): FiscalDocument
    {
        return $this->createFiscalDocument($billingDocument, $taxResult, FiscalDocumentType::Nfse, $billingDocument->id);
    }

    /**
     * @param  array<string, mixed>  $taxResult
     */
    public function buildNfseFromCycle(BillingCycle $cycle, ?Partner $partner, mixed $branch, array $taxResult): FiscalDocument
    {
        $billingDocument = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfse,
            'status' => 'draft',
            'commercial_document_id' => $cycle->commercial_document_id,
            'billing_cycle_id' => $cycle->id,
            'partner_id' => $partner?->id,
            'branch_id' => $branch?->id,
            'competence_date' => $cycle->period_end ?? now(),
            'due_date' => $cycle->due_date,
            'gross_amount' => $taxResult['gross_amount'],
            'tax_total' => $taxResult['tax_amount'],
            'withholding_amount' => $taxResult['withholding_amount'],
            'net_amount' => $taxResult['net_amount'],
            'subtotal' => $taxResult['gross_amount'],
            'total' => $taxResult['gross_amount'],
            'tax_snapshot' => $taxResult,
            'withholdings' => $taxResult['withholdings'],
        ]);

        return $this->enrichFiscalPayload($billingDocument, $taxResult, FiscalDocumentType::Nfse->value);
    }

    public function enrichFiscalPayload(FiscalDocument $document, ?array $taxResult = null, ?string $type = null): FiscalDocument
    {
        $document->load(['commercialDocument.items.product', 'partner', 'branch']);
        $commercialDocument = $document->commercialDocument;
        $taxResult ??= $document->tax_snapshot ?? $this->taxEngine->calculate([
            'base_amount' => (float) $document->gross_amount,
            'partner' => $document->partner,
            'branch' => $document->branch,
            'commercial_document' => $commercialDocument,
            'competence_date' => $document->competence_date?->toDateString(),
        ]);

        $this->ubTotalsValidator->assertValid($taxResult);

        $typeValue = $type ?? ($taxResult['dfe_type'] ?? 'nfse');
        $fiscalType = FiscalDocumentType::tryFrom($typeValue) ?? FiscalDocumentType::Nfse;
        $dps = $this->xmlBuilder->buildDpsPayload($document, $taxResult);

        $document->update([
            'type' => $document->type === FiscalDocumentType::RentalInvoice ? $document->type : $fiscalType,
            'subtotal' => $document->gross_amount,
            'tax_total' => $document->tax_total ?: ($taxResult['tax_amount'] ?? 0),
            'total' => $document->gross_amount,
            'model' => match ($fiscalType) {
                FiscalDocumentType::Nfse => 'DPS',
                FiscalDocumentType::Nfce => '65',
                default => '55',
            },
            'tp_ente_gov' => $document->partner?->tp_ente_gov,
            'tp_oper_gov' => $document->partner?->is_public_law ? 1 : null,
            'g_compra_gov' => $taxResult['reform']['g_compra_gov'] ?? null,
            'dps_payload' => $dps,
            'xml_content' => ($fiscalType === FiscalDocumentType::Nfse && ! empty($dps['dps_xml']))
                ? $dps['dps_xml']
                : $this->xmlBuilder->buildNfeUbXml($document, $taxResult),
            'metadata' => array_merge($document->metadata ?? [], [
                'cfop' => $taxResult['cfop'] ?? null,
                'c_trib_nac' => $taxResult['c_trib_nac'] ?? FiscalRates::CTRIB_NAC_RENTAL_MOVABLE,
                'commitment_number' => $commercialDocument?->commitment_number,
                'public_process_number' => $commercialDocument?->public_process_number,
                'ind_dest' => $taxResult['ind_dest'] ?? 0,
            ]),
            'tax_snapshot' => $taxResult,
        ]);

        $this->syncItems($document, $taxResult, $dps);

        return $document->fresh(['items']);
    }

    /**
     * @param  array<string, mixed>  $taxResult
     */
    private function createFiscalDocument(FiscalDocument $source, array $taxResult, FiscalDocumentType $type, ?string $parentId = null): FiscalDocument
    {
        $document = FiscalDocument::query()->create([
            'type' => $type,
            'status' => 'draft',
            'parent_id' => $parentId,
            'commercial_document_id' => $source->commercial_document_id,
            'billing_cycle_id' => $source->billing_cycle_id,
            'partner_id' => $source->partner_id,
            'branch_id' => $source->branch_id,
            'competence_date' => $source->competence_date,
            'due_date' => $source->due_date,
            'gross_amount' => $source->gross_amount,
            'tax_total' => $source->tax_total ?? $taxResult['tax_amount'] ?? 0,
            'withholding_amount' => $source->withholding_amount ?? $taxResult['withholding_amount'] ?? 0,
            'net_amount' => $source->net_amount,
            'subtotal' => $source->subtotal ?? $source->gross_amount,
            'total' => $source->total ?? $source->gross_amount,
            'tax_snapshot' => $taxResult,
            'withholdings' => $source->withholdings,
        ]);

        return $this->enrichFiscalPayload($document, $taxResult, $type->value);
    }

    /**
     * @param  array<string, mixed>  $taxResult
     * @param  array<string, mixed>  $dps
     */
    private function syncItems(FiscalDocument $fiscalDocument, array $taxResult, array $dps): void
    {
        $fiscalDocument->items()->delete();
        $document = $fiscalDocument->commercialDocument;
        $lines = $taxResult['classified_lines'] ?? [];
        $rentalBensMoveis = $dps['gLocBensMoveis'] ?? null;
        $lineReformAmounts = $taxResult['reform']['line_amounts'] ?? [];

        foreach ($document?->items ?? [] as $index => $item) {
            $line = $lines[$index] ?? [];
            $lineType = LineType::fromAlias((string) ($line['type'] ?? 'rental'));
            $isRentalLine = in_array($lineType, [LineType::RentalMovable, LineType::RentalRealty], true);

            $fiscalItem = FiscalDocumentItem::query()->create([
                'fiscal_document_id' => $fiscalDocument->id,
                'product_id' => $item->product_id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'total' => $item->total,
                'cfop' => $taxResult['cfop'] ?? null,
                'ncm' => $line['ncm'] ?? $item->product?->ncm?->code,
                'cst_ibs' => $taxResult['reform']['cst'] ?? FiscalRates::CST_IBS_INTEGRAL,
                'class_trib' => $taxResult['reform']['class_trib'] ?? FiscalRates::CLASS_TRIB_INTEGRAL,
                'c_trib_nac' => $line['c_trib_nac'] ?? $taxResult['c_trib_nac'] ?? FiscalRates::CTRIB_NAC_RENTAL_MOVABLE,
                'u_trib' => 'UN',
                'q_trib' => $item->quantity,
                'bens_moveis' => $isRentalLine ? $rentalBensMoveis : null,
            ]);

            $this->syncTaxes($fiscalItem, $taxResult, $index, $lineReformAmounts);
        }

        if (($document?->items ?? collect())->isEmpty()) {
            $fiscalItem = FiscalDocumentItem::query()->create([
                'fiscal_document_id' => $fiscalDocument->id,
                'description' => 'Locação de equipamentos',
                'quantity' => 1,
                'unit_price' => $fiscalDocument->gross_amount,
                'total' => $fiscalDocument->gross_amount,
                'c_trib_nac' => $taxResult['c_trib_nac'] ?? FiscalRates::CTRIB_NAC_RENTAL_MOVABLE,
                'cst_ibs' => $taxResult['reform']['cst'] ?? FiscalRates::CST_IBS_INTEGRAL,
                'class_trib' => $taxResult['reform']['class_trib'] ?? FiscalRates::CLASS_TRIB_INTEGRAL,
                'bens_moveis' => $rentalBensMoveis,
            ]);
            $this->syncTaxes($fiscalItem, $taxResult, 0, $lineReformAmounts);
        }
    }

    /**
     * @param  array<string, mixed>  $taxResult
     * @param  list<float>  $lineReformAmounts
     */
    private function syncTaxes(FiscalDocumentItem $fiscalItem, array $taxResult, int $lineIndex, array $lineReformAmounts): void
    {
        $legacy = $taxResult['legacy'] ?? [];
        $reform = $taxResult['reform'] ?? [];
        $goodsIcms = $legacy['icms']['goods'] ?? null;

        foreach (['icms', 'ipi', 'pis', 'cofins', 'iss'] as $code) {
            if (($legacy[$code]['amount'] ?? 0) > 0) {
                FiscalDocumentTax::query()->create([
                    'fiscal_document_item_id' => $fiscalItem->id,
                    'tax_code' => strtoupper($code),
                    'base_amount' => $legacy[$code]['base'] ?? $taxResult['base_amount'] ?? 0,
                    'rate' => $legacy[$code]['rate'] ?? 0,
                    'amount' => $legacy[$code]['amount'],
                    'groups' => ['cst' => $legacy[$code]['cst'] ?? null],
                ]);
            }
        }

        if ($goodsIcms) {
            foreach ([
                'FCP' => $goodsIcms['fcp'] ?? null,
                'ST' => $goodsIcms['st'] ?? null,
                'DIFAL' => $goodsIcms['difal'] ?? null,
            ] as $code => $block) {
                if (! is_array($block) || ($block['amount'] ?? 0) <= 0) {
                    continue;
                }
                FiscalDocumentTax::query()->create([
                    'fiscal_document_item_id' => $fiscalItem->id,
                    'tax_code' => $code,
                    'base_amount' => $block['base'] ?? $goodsIcms['base'] ?? 0,
                    'rate' => $block['rate'] ?? $block['internal_rate'] ?? 0,
                    'amount' => $block['amount'],
                    'groups' => $block,
                ]);
            }
        }

        if (($legacy['inss']['amount'] ?? 0) > 0) {
            FiscalDocumentTax::query()->create([
                'fiscal_document_item_id' => $fiscalItem->id,
                'tax_code' => 'INSS',
                'base_amount' => $taxResult['base_amount'] ?? 0,
                'rate' => $legacy['inss']['rate'] ?? 0,
                'amount' => $legacy['inss']['amount'],
                'groups' => [],
            ]);
        }

        $lineReformTotal = $lineReformAmounts[$lineIndex] ?? null;
        $reformBase = (float) ($reform['cbs']['base'] ?? $taxResult['base_amount'] ?? 0);
        $totalReform = (float) ($reform['total'] ?? 0);

        if ($lineReformTotal !== null && $totalReform > 0) {
            $share = $lineReformTotal / $totalReform;
            foreach (['cbs', 'ibs_state', 'ibs_municipal'] as $code) {
                $amount = FiscalRounding::money(((float) ($reform[$code]['amount'] ?? 0)) * $share);
                if ($amount <= 0) {
                    continue;
                }
                FiscalDocumentTax::query()->create([
                    'fiscal_document_item_id' => $fiscalItem->id,
                    'tax_code' => strtoupper($code),
                    'base_amount' => FiscalRounding::money($reformBase * ($lineReformTotal / max(0.01, $totalReform))),
                    'rate' => $reform[$code]['rate'] ?? 0,
                    'amount' => $amount,
                    'groups' => [
                        'cst' => $reform['cst'] ?? null,
                        'class_trib' => $reform['class_trib'] ?? null,
                        'g_trib_regular' => $reform['g_trib_regular'] ?? null,
                    ],
                ]);
            }

            return;
        }

        if ($lineIndex === 0) {
            foreach (['cbs', 'ibs_state', 'ibs_municipal'] as $code) {
                FiscalDocumentTax::query()->create([
                    'fiscal_document_item_id' => $fiscalItem->id,
                    'tax_code' => strtoupper($code),
                    'base_amount' => $reformBase,
                    'rate' => $reform[$code]['rate'] ?? 0,
                    'amount' => $reform[$code]['amount'] ?? 0,
                    'groups' => [
                        'cst' => $reform['cst'] ?? null,
                        'class_trib' => $reform['class_trib'] ?? null,
                        'g_trib_regular' => $reform['g_trib_regular'] ?? null,
                    ],
                ]);
            }
        }
    }
}
