<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;

final class ActivationCommercialProposalService
{
    public function __construct(
        private readonly ActivationFiscalPartnerResolver $partners,
        private readonly ActivationReturnReferenceResolver $returnReferences,
    ) {}

    public function proposeForFile(ActivationFile $file, string $branchRole): void
    {
        if ($file->fiscal_document_id === null) {
            return;
        }

        $normalized = $file->normalized;

        if (! is_array($normalized)) {
            return;
        }

        $classification = (string) ($file->classification['commercial_class'] ?? '');
        $commercialType = match ($classification) {
            'purchase_candidate' => 'purchase',
            'sale_candidate', 'retail_candidate' => 'sale',
            'devolucao' => $branchRole === 'issuer' ? 'sale_return' : 'purchase',
            default => null,
        };

        if ($commercialType === null) {
            return;
        }

        $reference = $classification === 'devolucao'
            ? $this->returnReferences->resolve($normalized)
            : ['fiscal' => null, 'commercial' => null, 'referenced_keys' => []];

        $naturalKey = 'commercial:'.$file->fiscal_document_id;

        if (ActivationProposal::query()->where('activation_project_id', $file->activation_project_id)
            ->where('natural_key', $naturalKey)->exists()) {
            return;
        }

        $fiscal = FiscalDocument::query()->find($file->fiscal_document_id);

        $existingCommercial = CommercialDocument::query()
            ->where('metadata->activation_fiscal_id', $file->fiscal_document_id)
            ->exists();

        $match = $existingCommercial
            ? ActivationProposalMatchStatus::Existing
            : ($classification === 'devolucao' && $reference['fiscal'] === null
                ? ActivationProposalMatchStatus::Conflict
                : ActivationProposalMatchStatus::New);

        $items = array_map(static fn (array $item): array => [
            'item_number' => $item['item_number'] ?? null,
            'description' => $item['description'] ?? '',
            'quantity' => $item['quantity'] ?? '0',
            'unit_price' => $item['unit_price'] ?? '0',
            'total' => $item['total'] ?? '0',
            'ncm' => $item['ncm'] ?? null,
            'gtin' => $item['barcode'] ?? null,
            'supplier_code' => $item['supplier_code'] ?? null,
        ], $normalized['items'] ?? []);

        ActivationProposal::query()->create([
            'activation_project_id' => $file->activation_project_id,
            'activation_file_id' => $file->id,
            'kind' => ActivationProposalKind::CommercialDocument,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Draft,
            'match_status' => $match,
            'natural_key' => $naturalKey,
            'payload' => [
                'commercial_type' => $commercialType,
                'branch_role' => $branchRole,
                'fiscal_document_id' => $file->fiscal_document_id,
                'activation_file_id' => $file->id,
                'partner_document' => $this->partners->resolveCounterpartyDocument($normalized, $branchRole),
                'issue_date' => $normalized['document']['issue_date'] ?? null,
                'number' => $normalized['document']['number'] ?? $fiscal?->number,
                'access_key' => $normalized['document']['access_key'] ?? $fiscal?->access_key,
                'subtotal' => $normalized['totals']['subtotal'] ?? '0',
                'total' => $normalized['totals']['total'] ?? '0',
                'freight_amount' => $normalized['totals']['freight_amount'] ?? '0',
                'discount' => $normalized['totals']['discount'] ?? '0',
                'items' => $items,
                'historical' => true,
                'skip_stock' => true,
                'referenced_access_keys' => $reference['referenced_keys'],
                'referenced_fiscal_id' => $reference['fiscal']?->id,
                'origin_commercial_id' => $reference['commercial']?->id,
            ],
            'current_snapshot' => $reference['fiscal'] ? [
                'access_key' => $reference['fiscal']->access_key,
                'number' => $reference['fiscal']->number,
            ] : null,
        ]);
    }
}
