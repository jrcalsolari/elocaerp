<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Organization\DocumentSequenceService;
use App\Support\Partner\InactivePartnerGuard;
use Illuminate\Support\Facades\DB;

class ProposalService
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
            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            // RN-PAR-05 (QA2-COM-031): parceiro inativo não recebe documento novo.
            InactivePartnerGuard::assertActive($partnerId);
            $salespersonId = $data['salesperson_id'] ?? null;
            $branchId = $data['branch_id'] ?? null;
            unset($data['items'], $data['partner_id'], $data['salesperson_id'], $data['salesperson'], $data['sales_channel']);

            $subtotal = collect($items)->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));

            $doc = CommercialDocument::query()->create(array_merge($data, [
                'type' => CommercialDocumentType::Proposal,
                'status' => CommercialDocumentStatus::Draft->value,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Proposal->value, $branchId),
                'subtotal' => $subtotal,
                'total' => $subtotal - (float) ($data['discount'] ?? 0),
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
            ]));

            if ($partnerId) {
                $doc->attachParty($partnerId, 'customer');
            }

            $doc->attachParty($salespersonId, 'salesperson');

            foreach ($items as $index => $item) {
                $doc->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'quantity' => $item['quantity'] ?? 1,
                    'unit_price' => $item['unit_price'] ?? 0,
                    'total' => $item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0),
                    'sort_order' => $index,
                ]);
            }

            return $doc->fresh(['items', 'parties']);
        });
    }
}
