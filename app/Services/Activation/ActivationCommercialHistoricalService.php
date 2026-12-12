<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\ActivationProposal;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentItem;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ActivationCommercialHistoricalService
{
    public function materialize(ActivationProposal $proposal): CommercialDocument
    {
        $payload = $proposal->payload;
        $fiscalId = (string) ($payload['fiscal_document_id'] ?? '');

        if ($fiscalId === '') {
            throw new InvalidArgumentException('Proposta comercial sem fiscal vinculado.');
        }

        $existing = CommercialDocument::query()
            ->where('metadata->activation_fiscal_id', $fiscalId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $fiscal = FiscalDocument::query()->findOrFail($fiscalId);
        $digits = BrazilianInputNormalizer::digitsOnly($payload['partner_document'] ?? null);
        $partner = $digits
            ? Partner::query()->where('document_digits', $digits)->first()
            : null;

        if ($partner === null) {
            throw new InvalidArgumentException('Aprove o parceiro da nota antes de gerar o documento comercial.');
        }

        if (($payload['commercial_type'] ?? '') === 'sale_return' && empty($payload['referenced_fiscal_id'])) {
            throw new InvalidArgumentException('Devolução sem nota de referência localizada — revise o XML ou importe a NF original antes.');
        }

        $type = match ($payload['commercial_type'] ?? 'purchase') {
            'sale' => CommercialDocumentType::Sale,
            'sale_return' => CommercialDocumentType::SaleReturn,
            default => CommercialDocumentType::PurchaseOrder,
        };

        return DB::transaction(function () use ($proposal, $payload, $fiscal, $partner, $type) {
            $commercial = CommercialDocument::query()->create([
                'type' => $type,
                'status' => CommercialDocumentStatus::Completed,
                'number' => (string) ($payload['number'] ?? $fiscal->number ?? 'HIST'),
                'branch_id' => $fiscal->branch_id,
                'issue_date' => $payload['issue_date'] ?? $fiscal->issue_date,
                'subtotal' => $payload['subtotal'] ?? $fiscal->subtotal,
                'freight_amount' => $payload['freight_amount'] ?? 0,
                'discount' => $payload['discount'] ?? 0,
                'total' => $payload['total'] ?? $fiscal->total,
                'notes' => 'Importação histórica — Implanter Agent (sem movimento de estoque).',
                'origin_document_id' => $payload['origin_commercial_id'] ?? null,
                'metadata' => [
                    'activation_import' => true,
                    'activation_fiscal_id' => $fiscal->id,
                    'activation_proposal_id' => $proposal->id,
                    'access_key' => $payload['access_key'] ?? $fiscal->access_key,
                    'referenced_fiscal_id' => $payload['referenced_fiscal_id'] ?? null,
                    'referenced_access_keys' => $payload['referenced_access_keys'] ?? [],
                    'skip_stock' => true,
                ],
            ]);

            foreach ($payload['items'] ?? [] as $index => $row) {
                $productId = $this->resolveProductId($row, $partner);

                $commercial->items()->create([
                    'product_id' => $productId,
                    'description' => $row['description'] ?? '',
                    'quantity' => $row['quantity'] ?? 0,
                    'unit_price' => $row['unit_price'] ?? 0,
                    'total' => $row['total'] ?? 0,
                    'sort_order' => $index,
                ]);

                $this->linkFiscalItemProduct($fiscal, $row, $productId);
            }

            $partyRole = match ($type) {
                CommercialDocumentType::Sale, CommercialDocumentType::SaleReturn => 'customer',
                default => 'supplier',
            };
            $commercial->attachParty($partner->id, $partyRole);

            $fiscal->update([
                'commercial_document_id' => $commercial->id,
                'partner_id' => $fiscal->partner_id ?? $partner->id,
            ]);

            return $commercial->fresh(['items']);
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function resolveProductId(array $row, Partner $partner): ?string
    {
        $gtinKey = UniqueKeyNormalizer::normalizeGtin($row['gtin'] ?? null);

        if ($gtinKey !== null) {
            $byGtin = Product::query()->where('gtin_key', $gtinKey)->value('id');

            if ($byGtin !== null) {
                return $byGtin;
            }
        }

        if (($row['supplier_code'] ?? '') !== '') {
            $link = ProductSupplier::query()
                ->where('partner_id', $partner->id)
                ->where('supplier_sku', (string) $row['supplier_code'])
                ->first();

            return $link?->product_id;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function linkFiscalItemProduct(FiscalDocument $fiscal, array $row, ?string $productId): void
    {
        if ($productId === null) {
            return;
        }

        $index = max(0, ((int) ($row['item_number'] ?? 1)) - 1);

        $fiscalItem = FiscalDocumentItem::query()
            ->where('fiscal_document_id', $fiscal->id)
            ->orderBy('id')
            ->skip($index)
            ->first();

        if ($fiscalItem !== null && $fiscalItem->product_id === null) {
            $fiscalItem->update(['product_id' => $productId]);
        }
    }
}
