<?php

namespace App\Services\Operation;

use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentItem;
use App\Models\FiscalDocumentTax;

class PurchaseFiscalSyncService
{
    public function isLockedImport(array $metadata): bool
    {
        return ($metadata['import_source'] ?? null) === 'xml';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sync(CommercialDocument $purchase, array $data): ?FiscalDocument
    {
        $incomingMetadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $metadata = array_merge($purchase->metadata ?? [], $incomingMetadata);

        if ($this->isLockedImport($metadata)) {
            return $this->resolveExisting($purchase);
        }

        $items = $data['items'] ?? [];

        if ($items === []) {
            return null;
        }

        $supplierId = $data['partner_id'] ?? $purchase->parties()->where('role', 'supplier')->value('partner_id');
        $icmsTot = $this->computeIcmsTot($items, $data);
        $taxTotal = round(collect($icmsTot)->only(['vICMS', 'vST', 'vIPI', 'vPIS', 'vCOFINS'])->sum(), 2);

        $fiscal = $this->resolveExisting($purchase) ?? new FiscalDocument;

        $fiscal->fill([
            'type' => FiscalDocumentType::NfPurchase,
            'status' => $fiscal->exists ? ($fiscal->status ?: 'draft') : 'draft',
            'commercial_document_id' => $purchase->id,
            'partner_id' => $supplierId,
            'branch_id' => $data['branch_id'] ?? $purchase->branch_id,
            'issue_date' => $data['issue_date'] ?? $purchase->issue_date,
            'number' => $data['nfe_number'] ?? $metadata['nfe_number'] ?? $fiscal->number,
            'series' => $data['nfe_series'] ?? $metadata['nfe_series'] ?? $fiscal->series,
            'access_key' => $data['nfe_access_key'] ?? $metadata['nfe_access_key'] ?? $fiscal->access_key,
            'subtotal' => $icmsTot['vProd'] ?? $purchase->subtotal,
            'tax_total' => $taxTotal,
            'total' => $icmsTot['vNF'] ?? $purchase->total,
            'gross_amount' => $icmsTot['vNF'] ?? $purchase->total,
            'net_amount' => $icmsTot['vNF'] ?? $purchase->total,
            'tax_snapshot' => [
                'icms_tot' => $icmsTot,
                'source' => 'manual_entry',
            ],
            'metadata' => array_merge($fiscal->metadata ?? [], [
                'source' => 'manual_entry',
            ]),
        ]);

        $fiscal->save();

        $this->syncItems($fiscal, $items);

        return $fiscal->fresh(['items.taxes']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, float>
     */
    public function computeIcmsTot(array $items, array $data): array
    {
        $totals = [
            'vProd' => 0.0,
            'vBC' => 0.0,
            'vICMS' => 0.0,
            'vBCST' => 0.0,
            'vST' => 0.0,
            'vIPI' => 0.0,
            'vPIS' => 0.0,
            'vCOFINS' => 0.0,
            'vFrete' => round((float) ($data['freight_amount'] ?? 0), 2),
            'vDesc' => round((float) ($data['discount'] ?? 0), 2),
            'vOutro' => 0.0,
        ];

        foreach ($items as $item) {
            if (! empty($item['is_service'])) {
                continue;
            }

            $quantity = (float) ($item['quantity'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $totals['vProd'] += round($quantity * $unitPrice, 2);

            $fiscal = is_array($item['fiscal'] ?? null) ? $item['fiscal'] : [];
            foreach ($fiscal['taxes'] ?? [] as $tax) {
                $code = (string) ($tax['tax_code'] ?? '');
                $base = round((float) ($tax['base_amount'] ?? 0), 2);
                $amount = round((float) ($tax['amount'] ?? 0), 2);

                if ($code === 'ICMS') {
                    $totals['vBC'] += $base;
                    $totals['vICMS'] += $amount;
                } elseif ($code === 'ST') {
                    $totals['vBCST'] += $base;
                    $totals['vST'] += $amount;
                } elseif ($code === 'IPI') {
                    $totals['vIPI'] += $amount;
                } elseif ($code === 'PIS') {
                    $totals['vPIS'] += $amount;
                } elseif ($code === 'COFINS') {
                    $totals['vCOFINS'] += $amount;
                }
            }
        }

        foreach ($totals as $key => $value) {
            $totals[$key] = round($value, 2);
        }

        $totals['vNF'] = round(
            $totals['vProd'] + $totals['vST'] + $totals['vIPI'] + $totals['vFrete'] - $totals['vDesc'],
            2,
        );

        return $totals;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItems(FiscalDocument $fiscal, array $items): void
    {
        $existingItemIds = $fiscal->items()->pluck('id');
        if ($existingItemIds->isNotEmpty()) {
            FiscalDocumentTax::query()->whereIn('fiscal_document_item_id', $existingItemIds)->delete();
        }
        $fiscal->items()->delete();

        foreach ($items as $item) {
            if (! empty($item['is_service'])) {
                continue;
            }

            $fiscalData = is_array($item['fiscal'] ?? null) ? $item['fiscal'] : [];
            $quantity = (float) ($item['quantity'] ?? 1);
            $unitPrice = (float) ($item['unit_price'] ?? 0);

            $fiscalItem = FiscalDocumentItem::query()->create([
                'fiscal_document_id' => $fiscal->id,
                'product_id' => $item['product_id'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => round($quantity * $unitPrice, 2),
                'cfop' => $fiscalData['cfop'] ?? null,
                'ncm' => $fiscalData['ncm'] ?? null,
                'cst_icms' => $fiscalData['cst_icms'] ?? null,
            ]);

            foreach ($fiscalData['taxes'] ?? [] as $tax) {
                $groups = is_array($tax['groups'] ?? null) ? $tax['groups'] : [];
                if (! empty($fiscalData['cst_icms'])) {
                    $groups['cst'] = (string) $fiscalData['cst_icms'];
                }
                if (($fiscalData['orig'] ?? '') !== '') {
                    $groups['orig'] = (string) $fiscalData['orig'];
                }

                FiscalDocumentTax::query()->create([
                    'fiscal_document_item_id' => $fiscalItem->id,
                    'tax_code' => (string) ($tax['tax_code'] ?? ''),
                    'base_amount' => round((float) ($tax['base_amount'] ?? 0), 2),
                    'rate' => round((float) ($tax['rate'] ?? 0), 4),
                    'amount' => round((float) ($tax['amount'] ?? 0), 2),
                    'groups' => array_filter($groups, fn ($value) => $value !== null && $value !== ''),
                ]);
            }
        }
    }

    private function resolveExisting(CommercialDocument $purchase): ?FiscalDocument
    {
        $fiscalId = $purchase->metadata['fiscal_document_id'] ?? null;

        if ($fiscalId) {
            return FiscalDocument::query()->find($fiscalId);
        }

        return FiscalDocument::query()
            ->where('commercial_document_id', $purchase->id)
            ->first();
    }
}
