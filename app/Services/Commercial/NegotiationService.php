<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Organization\DocumentSequenceService;
use App\Support\Partner\InactivePartnerGuard;
use Illuminate\Support\Facades\DB;

class NegotiationService
{
    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $partnerId = $data['partner_id'] ?? null;
            // RN-PAR-05 (QA2-COM-031): parceiro inativo não recebe documento novo.
            InactivePartnerGuard::assertActive($partnerId);
            $salespersonId = $data['salesperson_id'] ?? null;
            $branchId = $data['branch_id'] ?? null;
            unset($data['partner_id'], $data['salesperson_id'], $data['salesperson'], $data['sales_channel']);

            $doc = CommercialDocument::query()->create(array_merge($data, [
                'type' => CommercialDocumentType::Negotiation,
                'status' => CommercialDocumentStatus::Draft->value,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Negotiation->value, $branchId),
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
            ]));

            if ($partnerId) {
                $doc->attachParty($partnerId, 'customer');
            }

            $doc->attachParty($salespersonId, 'salesperson');

            return $doc->fresh(['parties']);
        });
    }
}
