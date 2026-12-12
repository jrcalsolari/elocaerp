<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreWarehouseRequest;
use App\Http\Requests\Settings\UpdateWarehouseRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Tql\TqlRelationValues;
use App\Support\Tql\WarehouseTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WarehouseController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = WarehouseTqlFields::definitions();
        $fields['branch']['values'] = TqlRelationValues::branches();
        $fields['technician']['values'] = TqlRelationValues::fieldTechnicians();

        $query = Warehouse::query()->with(['branch', 'fieldTechnician.partner']);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            WarehouseTqlFields::labels(),
            ['code', 'name'],
        );

        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $fieldTechnicians = TqlRelationValues::fieldTechnicians();

        return Inertia::render('Settings/Warehouses/Index', [
            'warehouses' => ListQuery::paginate($query, $request, ['code', 'name', 'branch_id', 'active', 'created_at'], 'name', 'asc'),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'branches' => $branches,
            'fieldTechnicians' => $fieldTechnicians,
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('warehouses'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                Warehouse::class,
                fn () => ['record' => null, 'branches' => $branches, 'fieldTechnicians' => $fieldTechnicians],
                fn (Warehouse $warehouse) => [
                    'record' => $warehouse->loadMissing('fieldTechnician.partner'),
                    'branches' => $branches,
                    'fieldTechnicians' => $fieldTechnicians,
                ],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'warehouses');
    }

    public function store(StoreWarehouseRequest $request): RedirectResponse
    {
        $record = Warehouse::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'warehouse', $record, 'Depósito criado.');
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($request->validated());

        return $this->backWithRelationSaved($request, 'warehouse', $warehouse->fresh(), 'Depósito atualizado.');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        return $this->deleteModel($warehouse, 'Depósito removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, Warehouse::class, 'Depósitos removidos.');
    }
}
