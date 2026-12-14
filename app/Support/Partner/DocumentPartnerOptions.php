<?php

namespace App\Support\Partner;

use App\Models\CommercialDocument;
use App\Models\Partner;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * RN-PAR-05 (QA2-COM-031): opções de cliente dos formulários de documento comercial. Documento novo só oferece
 * clientes ativos; na edição, o cliente já gravado continua na lista, com o selo "(inativo)" no nome.
 */
class DocumentPartnerOptions
{
    /** Modais de edição: o registro aberto é o próprio documento editado (no duplicar, `_record` é a origem). */
    private const EDIT_MODALS = ['edit', 'edit-sale', 'edit-quotation', 'edit-rental'];

    /**
     * @return Collection<int, array{id: string, name: string, inactive?: bool}>
     */
    public static function clients(?string $currentPartnerId = null): Collection
    {
        $options = Partner::query()
            ->where('is_client', true)
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', InactivePartnerGuard::INACTIVE_STATUS))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Partner $partner) => ['id' => (string) $partner->id, 'name' => (string) $partner->name]);

        if (! filled($currentPartnerId) || $options->contains('id', $currentPartnerId)) {
            return $options->values();
        }

        $current = Partner::query()->whereKey($currentPartnerId)->first(['id', 'name', 'status']);

        if ($current === null) {
            return $options->values();
        }

        $inactive = (string) $current->status === InactivePartnerGuard::INACTIVE_STATUS;

        return $options
            ->push([
                'id' => (string) $current->id,
                'name' => $inactive ? "{$current->name} (inativo)" : (string) $current->name,
                'inactive' => $inactive,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Cliente do documento em edição no modal (null em criação e duplicação).
     */
    public static function editedDocumentPartnerId(?Request $request): ?string
    {
        if ($request === null || ! in_array((string) $request->input('_modal'), self::EDIT_MODALS, true)) {
            return null;
        }

        $recordId = $request->input('_record');

        if (! filled($recordId)) {
            return null;
        }

        return CommercialDocument::query()
            ->whereKey($recordId)
            ->first()
            ?->parties()
            ->whereIn('role', ['customer', 'client'])
            ->value('partner_id');
    }
}
