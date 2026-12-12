<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentItem;
use App\Models\FiscalDocumentTax;
use App\Models\Partner;
use App\Support\Fiscal\FiscalDocumentTaxCode;

class FiscalDocumentImportMapper
{
    /**
     * @param  array<string, mixed>  $parsed
     * @param  list<array{product_id: string|null, fiscal_item: array<string, mixed>}>  $mappedItems
     */
    public function createFromParsed(
        array $parsed,
        CommercialDocument $purchase,
        Partner $supplier,
        array $mappedItems,
    ): FiscalDocument {
        $fiscal = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::NfPurchase,
            'status' => 'imported',
            'number' => $parsed['nfe_number'] ?: substr($parsed['access_key'], -9),
            'access_key' => $parsed['access_key'],
            'commercial_document_id' => $purchase->id,
            'partner_id' => $supplier->id,
            'branch_id' => $purchase->branch_id,
            'issue_date' => $parsed['issue_date'],
            'model' => $parsed['model'] ?? '55',
            'series' => $parsed['series'] ?? null,
            'fin_nfe' => $parsed['fin_nfe'] ?? null,
            'subtotal' => $parsed['subtotal'],
            'tax_total' => $parsed['tax_total'],
            'total' => $parsed['total'],
            'gross_amount' => $parsed['total'],
            'net_amount' => $parsed['total'],
            'tax_snapshot' => [
                'icms_tot' => $parsed['icms_tot'] ?? [],
                'source' => 'xml_import',
            ],
            'metadata' => [
                'nature' => $parsed['nature'] ?? null,
                'purchase_order_ref' => $parsed['purchase_order_ref'] ?? null,
                'import_warnings' => $parsed['import_warnings'] ?? [],
            ],
            'xml_content' => $parsed['xml_content'],
            'protocol' => $parsed['protocol'] ?? null,
            'authorized_at' => $parsed['protocol'] ? now() : null,
        ]);

        foreach ($mappedItems as $index => $row) {
            $source = $row['fiscal_item'];
            $fiscalItem = FiscalDocumentItem::query()->create([
                'fiscal_document_id' => $fiscal->id,
                'product_id' => $row['product_id'],
                'description' => $source['description'],
                'quantity' => $source['quantity'],
                'unit_price' => $source['unit_price'],
                'total' => $source['total'],
                'cfop' => $source['cfop'],
                'ncm' => $source['ncm'],
                'cst_icms' => $source['cst_icms'],
                'u_trib' => $source['u_trib'],
                'q_trib' => $source['q_trib'],
            ]);

            foreach ($source['taxes'] as $tax) {
                FiscalDocumentTax::query()->create([
                    'fiscal_document_item_id' => $fiscalItem->id,
                    'tax_code' => FiscalDocumentTaxCode::forStorage($tax['tax_code'] ?? null),
                    'base_amount' => $tax['base_amount'],
                    'rate' => $tax['rate'],
                    'amount' => $tax['amount'],
                    'groups' => $tax['groups'] ?? [],
                ]);
            }
        }

        return $fiscal->fresh(['items.taxes']);
    }
}
