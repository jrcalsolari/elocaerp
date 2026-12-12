<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\UniqueKeyNormalizer;

final class ActivationProductSupplierProposalService
{
    /**
     * Vínculo produto × fornecedor só faz sentido em nota de entrada: quando a empresa é a emitente
     * (venda), o item é produto próprio e não há fornecedor a vincular.
     *
     * @param  array<string, mixed>  $normalized
     */
    public function proposeForFile(ActivationFile $file, array $normalized, string $branchRole = 'recipient'): void
    {
        if ($branchRole === 'issuer') {
            return;
        }

        $issuer = $normalized['participants']['issuer'] ?? [];
        $supplierDigits = BrazilianInputNormalizer::digitsOnly($issuer['document'] ?? null);

        if ($supplierDigits === null || $supplierDigits === '') {
            return;
        }

        $supplier = Partner::query()->where('document_digits', $supplierDigits)->first();
        $projectId = (string) $file->activation_project_id;

        foreach ($normalized['items'] ?? [] as $item) {
            $sku = (string) ($item['supplier_code'] ?? '');

            if ($sku === '') {
                continue;
            }

            $gtinKey = UniqueKeyNormalizer::normalizeGtin($item['barcode'] ?? null);
            $naturalKey = 'product_supplier:'.$supplierDigits.':'.$sku;

            if (ActivationProposal::query()
                ->where('activation_project_id', $projectId)
                ->where('natural_key', $naturalKey)
                ->exists()) {
                continue;
            }

            $product = $gtinKey !== null
                ? Product::query()->where('gtin_key', $gtinKey)->first()
                : null;

            $linkExists = $product !== null && $supplier !== null
                && ProductSupplier::query()
                    ->where('product_id', $product->id)
                    ->where('partner_id', $supplier->id)
                    ->where('supplier_sku', $sku)
                    ->exists();

            ActivationProposal::query()->create([
                'activation_project_id' => $projectId,
                'activation_file_id' => $file->id,
                'kind' => ActivationProposalKind::ProductSupplier,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Draft,
                'match_status' => $linkExists ? ActivationProposalMatchStatus::Existing : ActivationProposalMatchStatus::New,
                'natural_key' => $naturalKey,
                'payload' => [
                    'supplier_document' => $issuer['document'] ?? '',
                    'supplier_sku' => $sku,
                    'gtin' => $item['barcode'] ?? null,
                    'product_description' => $item['description'] ?? '',
                    'product_id' => $product?->id,
                    'partner_id' => $supplier?->id,
                ],
                'current_snapshot' => null,
            ]);
        }
    }
}
