<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Enums\ActivityEvent;

final class CommercialDocumentPartyAutomationService
{
    /**
     * @return array{document_id: string, number: ?string, type: string, status: string, parties: list<array{role: string, partner_id: string, partner_name: ?string}>}
     */
    public function partiesSnapshot(CommercialDocument $document): array
    {
        $document->loadMissing(['parties.partner:id,name']);

        $type = $document->type instanceof CommercialDocumentType
            ? $document->type->value
            : (string) $document->type;

        return [
            'document_id' => (string) $document->id,
            'number' => $document->number,
            'type' => $type,
            'status' => (string) $document->status,
            'parties' => $document->parties->map(fn ($row) => [
                'role' => (string) $row->role,
                'partner_id' => (string) $row->partner_id,
                'partner_name' => $row->partner?->name,
            ])->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $types  valores de CommercialDocumentType
     * @return list<array<string, mixed>>
     */
    public function customerDocumentHistory(CommercialDocument $document, array $types = ['sale', 'rental'], int $limit = 10): array
    {
        $document->loadMissing('customer.partner');
        $customerId = $document->customer?->partner_id;

        if (! filled($customerId)) {
            return [];
        }

        $query = CommercialDocument::query()
            ->where('id', '!=', $document->id)
            ->whereHas('parties', fn ($q) => $q->where('role', 'customer')->where('partner_id', $customerId))
            ->with(['parties.partner:id,name'])
            ->latest('updated_at')
            ->limit($limit);

        if ($types !== []) {
            $query->whereIn('type', $types);
        }

        return $query->get()->map(function (CommercialDocument $row) {
            $type = $row->type instanceof CommercialDocumentType ? $row->type->value : (string) $row->type;
            $parties = $row->parties->map(fn ($p) => [
                'role' => (string) $p->role,
                'partner_id' => (string) $p->partner_id,
                'partner_name' => $p->partner?->name,
            ])->all();

            return [
                'id' => $row->id,
                'number' => $row->number,
                'type' => $type,
                'status' => (string) $row->status,
                'updated_at' => $row->updated_at?->toIso8601String(),
                'parties' => $parties,
            ];
        })->all();
    }

    public function setParty(
        CommercialDocument $document,
        string $partnerId,
        string $role,
        ?string $causerLabel = null,
    ): array {
        $partner = Partner::query()->find($partnerId);
        if ($partner === null) {
            return ['ok' => false, 'error' => 'Parceiro não encontrado.'];
        }

        $allowedRoles = ['customer', 'carrier', 'salesperson', 'supplier', 'technician'];
        if (! in_array($role, $allowedRoles, true)) {
            return ['ok' => false, 'error' => 'Papel inválido.'];
        }

        DB::transaction(function () use ($document, $partnerId, $role, $partner, $causerLabel): void {
            $document->parties()->where('role', $role)->delete();
            $document->attachParty($partnerId, $role);

            $label = $causerLabel ?: 'Automação';
            activity()
                ->performedOn($document)
                ->event(ActivityEvent::Updated)
                ->withProperties([
                    'action' => "Parceiro ({$role}) definido: {$partner->name}.",
                    'partner_id' => $partnerId,
                    'role' => $role,
                ])
                ->log($label);
        });

        return [
            'ok' => true,
            'document_id' => $document->id,
            'role' => $role,
            'partner_id' => $partnerId,
            'partner_name' => $partner->name,
        ];
    }

    public function resolveDocument(?string $documentId, ?CommercialDocument $triggerDocument): ?CommercialDocument
    {
        if (filled($documentId)) {
            return CommercialDocument::query()->find($documentId);
        }

        return $triggerDocument;
    }
}
