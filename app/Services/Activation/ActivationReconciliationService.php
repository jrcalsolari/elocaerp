<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Support\Activation\ActivationXmlProductIdentity;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\UniqueKeyNormalizer;

final class ActivationReconciliationService
{
    public function __construct(
        private readonly ActivationBranchResolver $branches,
    ) {}

    /**
     * Propõe parceiros e produtos do XML. A empresa do próprio tenant (pelo cadastro de filiais ou, numa implantação
     * ainda sem filial gravada, pelo papel inferido no XML) nunca vira parceiro nem fornecedor dos próprios produtos.
     */
    public function reconcileFile(ActivationFile $file, ?string $branchRole = null): void
    {
        $normalized = $file->normalized;

        if (! is_array($normalized)) {
            return;
        }

        $projectId = $file->activation_project_id;
        $issuer = $normalized['participants']['issuer'] ?? [];
        $recipient = $normalized['participants']['recipient'] ?? [];
        $issuerIsOwnCompany = $branchRole === 'issuer' || $this->branches->isOwnBranchDocument($issuer['document'] ?? null);
        $recipientIsOwnCompany = $branchRole === 'recipient' || $this->branches->isOwnBranchDocument($recipient['document'] ?? null);

        if (! $issuerIsOwnCompany) {
            $this->proposePartner($projectId, $file, $issuer, 'supplier', $normalized);
        }

        if (! $recipientIsOwnCompany) {
            $this->proposePartner($projectId, $file, $recipient, 'client', $normalized);
        }

        $carrier = $normalized['participants']['carrier'] ?? null;

        if (is_array($carrier) && ! $this->branches->isOwnBranchDocument($carrier['document'] ?? null)) {
            $this->proposePartner($projectId, $file, $carrier, 'carrier', $normalized);
        }

        foreach ($normalized['items'] as $item) {
            $this->proposeProduct($projectId, $file, $item, $issuerIsOwnCompany ? [] : $issuer);
        }
    }

    /**
     * @param  array<string, mixed>  $participant
     * @param  array<string, mixed>  $normalized
     */
    private function proposePartner(
        string $projectId,
        ActivationFile $file,
        array $participant,
        string $role,
        array $normalized,
    ): void {
        $digits = BrazilianInputNormalizer::digitsOnly($participant['document'] ?? null) ?? '';

        if ($digits === '') {
            return;
        }

        $naturalKey = 'partner:'.$digits.':'.$role;
        $existing = Partner::query()->where('document_digits', $digits)->first();
        $flag = match ($role) {
            'supplier' => 'is_supplier',
            'carrier' => 'is_carrier',
            default => 'is_client',
        };

        $payload = [
            'role' => $role,
            'document' => $participant['document'] ?? '',
            'name' => $participant['name'] ?? '',
            'trade_name' => $participant['trade_name'] ?? null,
            'state_registration' => $participant['state_registration'] ?? null,
            'email' => $participant['email'] ?? null,
            'address' => $participant['address'] ?? [],
            $flag => true,
        ];

        if ($existing === null) {
            $this->upsertProposal($projectId, $file, ActivationProposalKind::Partner, $naturalKey, ActivationProposalMatchStatus::New, $payload, null);

            return;
        }

        $snapshot = [
            'name' => $existing->name,
            'state_registration' => $existing->state_registration,
            'email' => $existing->email,
        ];

        $conflict = $existing->name !== '' && strcasecmp(trim($existing->name), trim((string) ($participant['name'] ?? ''))) !== 0;

        if ($conflict) {
            $this->upsertProposal($projectId, $file, ActivationProposalKind::Partner, $naturalKey, ActivationProposalMatchStatus::Conflict, $payload, $snapshot);

            return;
        }

        if (! (bool) $existing->{$flag}) {
            $this->upsertProposal($projectId, $file, ActivationProposalKind::Partner, $naturalKey, ActivationProposalMatchStatus::Role, $payload, $snapshot);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $issuer
     */
    private function proposeProduct(string $projectId, ActivationFile $file, array $item, array $issuer): void
    {
        $gtinKey = UniqueKeyNormalizer::normalizeGtin($item['barcode'] ?? null);
        $supplierDigits = BrazilianInputNormalizer::digitsOnly($issuer['document'] ?? null);

        $product = null;

        if ($gtinKey !== null) {
            $product = Product::query()->where('gtin_key', $gtinKey)->first();
        }

        $supplierPartner = $supplierDigits
            ? Partner::query()->where('document_digits', $supplierDigits)->first()
            : null;

        if ($product === null && $supplierPartner !== null && ($item['supplier_code'] ?? '') !== '') {
            $link = ProductSupplier::query()
                ->where('partner_id', $supplierPartner->id)
                ->where('supplier_sku', (string) $item['supplier_code'])
                ->first();

            $product = $link?->product;
        }

        $naturalKey = 'product:'.ActivationXmlProductIdentity::key($item);

        $payload = [
            'name' => $item['description'] ?? '',
            'unit' => $item['unit'] ?? 'UN',
            'gtin' => $item['barcode'] ?? null,
            'ncm' => $item['ncm'] ?? null,
            'supplier_code' => $item['supplier_code'] ?? null,
            'supplier_document' => $issuer['document'] ?? null,
        ];

        if ($product === null) {
            $this->upsertProposal($projectId, $file, ActivationProposalKind::Product, $naturalKey, ActivationProposalMatchStatus::New, $payload, null);

            return;
        }

        $snapshot = [
            'name' => $product->name,
            'unit' => $product->unit,
            'ncm_id' => $product->ncm_id,
        ];

        $ncmConflict = false;

        if (($item['ncm'] ?? '') !== '' && $product->ncm_id) {
            $ncm = Ncm::query()->find($product->ncm_id);
            $ncmConflict = $ncm && $ncm->code !== preg_replace('/\D/', '', (string) $item['ncm']);
        }

        if ($ncmConflict || strcasecmp(trim($product->name), trim((string) ($item['description'] ?? ''))) !== 0) {
            $this->upsertProposal($projectId, $file, ActivationProposalKind::Product, $naturalKey, ActivationProposalMatchStatus::Conflict, $payload, $snapshot);

            return;
        }

        if ($supplierPartner && ($item['supplier_code'] ?? '') !== '') {
            $hasLink = ProductSupplier::query()
                ->where('product_id', $product->id)
                ->where('partner_id', $supplierPartner->id)
                ->where('supplier_sku', (string) $item['supplier_code'])
                ->exists();

            if (! $hasLink) {
                $payload['existing_product_id'] = $product->id;
                $this->upsertProposal($projectId, $file, ActivationProposalKind::Product, $naturalKey.':link', ActivationProposalMatchStatus::Role, $payload, $snapshot);
            }
        }
    }

    private function upsertProposal(
        string $projectId,
        ActivationFile $file,
        ActivationProposalKind $kind,
        string $naturalKey,
        ActivationProposalMatchStatus $matchStatus,
        array $payload,
        ?array $snapshot,
    ): void {
        $proposal = ActivationProposal::query()->firstOrNew([
            'activation_project_id' => $projectId,
            'natural_key' => $naturalKey,
        ]);

        $isNew = ! $proposal->exists;

        $proposal->fill([
            'activation_file_id' => $file->id,
            'kind' => $kind,
            'status' => ActivationProposalStatus::Pending,
            'match_status' => $matchStatus,
            'payload' => $payload,
            'current_snapshot' => $snapshot,
        ]);

        if ($isNew || in_array($kind, [
            ActivationProposalKind::Partner,
            ActivationProposalKind::Product,
            ActivationProposalKind::OperationNature,
        ], true)) {
            $proposal->review_state = ActivationProposalReviewState::Ready;
        }

        $proposal->save();
    }
}
