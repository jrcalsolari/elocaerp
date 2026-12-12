<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Ncm;
use App\Models\Product;
use App\Support\UniqueKeyNormalizer;

final class ActivationNcmProposalBuilder
{
    /**
     * @param  list<array{code: string, occurrences: int, missing_in_catalog: bool, suggested_code?: string|null, evidence?: string|null, file_ids?: list<string>}>  $rows
     */
    public function upsertFromBatch(ActivationProject $project, array $rows): int
    {
        $count = 0;
        $projectId = (string) $project->id;

        foreach ($rows as $row) {
            $code = (string) ($row['code'] ?? '');

            if ($code === '') {
                continue;
            }

            $needsFix = (bool) ($row['missing_in_catalog'] ?? false)
                || isset($row['suggested_code']);

            if (! $needsFix) {
                continue;
            }

            $suggested = Ncm::normalizeCode((string) ($row['suggested_code'] ?? '')) ?? null;
            $targetNcm = $suggested !== null ? Ncm::query()->where('code', $suggested)->first() : null;

            $products = Product::query()
                ->whereHas('ncm', fn ($q) => $q->where('code', $code))
                ->limit(5)
                ->get();

            if ($products->isEmpty()) {
                $naturalKey = 'product:ncm_correction:'.$code;
                $this->upsertProposal($projectId, $naturalKey, null, [
                    'action' => 'ncm_correction',
                    'source' => 'post_collection_ncm',
                    'name' => 'NCM '.$code.' (correção pendente)',
                    'ncm' => $code,
                    'suggested_ncm_code' => $suggested,
                    'suggested_ncm_id' => $targetNcm?->id,
                    'evidence' => $row['evidence'] ?? null,
                    'occurrences' => $row['occurrences'] ?? 0,
                ], $row['file_ids'][0] ?? null, ActivationProposalMatchStatus::New);

                $count++;

                continue;
            }

            foreach ($products as $product) {
                if ($suggested === null || $targetNcm === null) {
                    continue;
                }

                $naturalKey = 'product:'.$product->id.':ncm_correction';
                $this->upsertProposal($projectId, $naturalKey, $product->id, [
                    'action' => 'ncm_correction',
                    'source' => 'post_collection_ncm',
                    'existing_product_id' => $product->id,
                    'name' => $product->name,
                    'ncm' => $code,
                    'suggested_ncm_id' => $targetNcm->id,
                    'suggested_ncm_code' => $targetNcm->code,
                    'ncm_id' => $targetNcm->id,
                    'gtin' => $product->gtin,
                    'evidence' => $row['evidence'] ?? null,
                ], $row['file_ids'][0] ?? null, ActivationProposalMatchStatus::Conflict, [
                    'ncm_id' => $product->ncm_id,
                ]);

                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $snapshot
     */
    private function upsertProposal(
        string $projectId,
        string $naturalKey,
        ?string $productId,
        array $payload,
        ?string $fileId,
        ActivationProposalMatchStatus $matchStatus,
        ?array $snapshot = null,
    ): void {
        $existing = ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->where('natural_key', $naturalKey)
            ->first();

        if ($existing !== null && $existing->status !== ActivationProposalStatus::Pending) {
            return;
        }

        ActivationProposal::query()->updateOrCreate(
            [
                'activation_project_id' => $projectId,
                'natural_key' => $naturalKey,
            ],
            [
                'activation_file_id' => $fileId,
                'kind' => ActivationProposalKind::Product,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => $matchStatus,
                'payload' => array_merge($payload, [
                    'supplier_code' => $payload['supplier_code'] ?? UniqueKeyNormalizer::normalizeSku('NCM-'.($payload['ncm'] ?? '')),
                ]),
                'current_snapshot' => $snapshot,
            ],
        );
    }
}
