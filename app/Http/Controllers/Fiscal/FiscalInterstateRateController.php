<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Fiscal\StoreInterstateRateRequest;
use App\Http\Requests\Fiscal\UpdateInterstateRateRequest;
use App\Models\FiscalInterstateRate;
use App\Services\Fiscal\FiscalCatalogSyncService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\FiscalInterstateRateTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FiscalInterstateRateController extends Controller
{
    use ExportsCatalogList;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = FiscalInterstateRateTqlFields::definitions();
        $query = FiscalInterstateRate::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql);
        $query->search($filterValues['search']);

        return Inertia::render('Fiscal/InterstateRates/Index', [
            'rates' => ListQuery::paginate(
                $query,
                $request,
                ['origin_state', 'dest_state', 'rate_percent', 'active', 'created_at'],
                'origin_state',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => FiscalInterstateRateTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('interstate-rates'),
            'brazilianStates' => collect(config('locerp.brazilian_states', []))
                ->map(fn ($label, $code) => ['code' => $code, 'label' => $label])
                ->values()
                ->all(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                FiscalInterstateRate::class,
                fn () => ['record' => null],
                fn (FiscalInterstateRate $fiscalInterstateRate) => ['record' => $fiscalInterstateRate],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'interstate-rates');
    }

    public function store(StoreInterstateRateRequest $request): RedirectResponse
    {
        FiscalInterstateRate::query()->create($request->validated());

        return back()->with('success', 'Alíquota interestadual cadastrada.');
    }

    public function update(UpdateInterstateRateRequest $request, FiscalInterstateRate $fiscalInterstateRate): RedirectResponse
    {
        $fiscalInterstateRate->update($request->validated());

        return back()->with('success', 'Alíquota interestadual atualizada.');
    }

    public function destroy(FiscalInterstateRate $fiscalInterstateRate): RedirectResponse
    {
        return $this->deleteModel($fiscalInterstateRate, 'Alíquota interestadual removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, FiscalInterstateRate::class, 'Alíquotas interestaduais removidas.');
    }

    public function sync(FiscalCatalogSyncService $sync): RedirectResponse
    {
        $count = $sync->syncInterstateRates();

        return back()->with('success', "Tabela CONFAZ interestadual sincronizada ({$count} pares).");
    }
}
