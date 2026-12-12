<?php

namespace App\Support\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Redirect seguro de rotas GET create/edit legadas para a listagem + overlay.
 *
 * A URL visível fica só no path do index (estilo vue-router-tab).
 * O tipo de modal e extras (partner_id, document_id, …) vão em flash `workspace_modal`.
 */
final class WorkspaceModalRedirect
{
    /**
     * rota.create|edit => [indexRoute, modalType]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const SAFE_CREATE_TARGETS = [
        'commercial.quotations.create' => ['commercial.quotations.index', 'quotation'],
        'commercial.rentals.create' => ['commercial.rentals.index', 'rental'],
        'commercial.price-tables.create' => ['commercial.price-tables.index', 'create'],
        'operation.sales.create' => ['operation.sales.index', 'create'],
        'operation.shipments.create' => ['operation.shipments.index', 'create'],
        'operation.rental-returns.create' => ['operation.rental-returns.index', 'create'],
        'operation.returns.create' => ['operation.returns.index', 'create'],
        'operation.purchases.create' => ['operation.purchases.index', 'create'],
        'operation.service-orders.create' => ['operation.service-orders.index', 'create'],
        'operation.inspections.create' => ['operation.inspections.index', 'create'],
        'financial.titles.create' => ['financial.titles.index', 'create'],
        'fiscal.documents.create' => ['fiscal.documents.index', 'create'],
    ];

    public static function forCreate(Request $request, string $createRouteName): ?RedirectResponse
    {
        $target = self::SAFE_CREATE_TARGETS[$createRouteName] ?? null;

        if ($target === null) {
            return null;
        }

        [$indexRoute, $modalType] = $target;

        $query = $request->query();
        unset($query['_modal'], $query['_record']);

        return redirect()
            ->route($indexRoute)
            ->with('workspace_modal', [
                'type' => $modalType,
                'recordId' => null,
                'data' => $query,
            ]);
    }
}
