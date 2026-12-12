<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreChartOfAccountRequest;
use App\Http\Requests\Settings\UpdateChartOfAccountRequest;
use App\Models\ChartOfAccount;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\CodedOptionLabel;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\ChartOfAccountTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChartOfAccountController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $parentOptions = ChartOfAccount::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'name']);

        $fields = ChartOfAccountTqlFields::definitions();
        $fields['parent_id']['values'] = $parentOptions
            ->map(fn ($account) => ['id' => (string) $account->id, 'name' => CodedOptionLabel::format($account->code, $account->name)])
            ->all();

        $query = ChartOfAccount::query()->with('parent:id,code,name');
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['code', 'name']);

        return Inertia::render('Settings/ChartOfAccounts/Index', [
            'accounts' => ListQuery::paginate($query, $request, ['code', 'name', 'type', 'active', 'created_at'], 'code', 'asc'),
            'filters' => ListQuery::filters($request, $filterValues),
            'parentOptions' => $parentOptions,
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => ChartOfAccountTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('chart-of-accounts'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                ChartOfAccount::class,
                fn () => ['record' => null, 'parentOptions' => $parentOptions],
                fn (ChartOfAccount $chartOfAccount) => ['record' => $chartOfAccount, 'parentOptions' => $parentOptions],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'chart-of-accounts');
    }

    public function store(StoreChartOfAccountRequest $request): RedirectResponse
    {
        $record = ChartOfAccount::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'chartOfAccount', $record, 'Conta contábil criada.');
    }

    public function update(UpdateChartOfAccountRequest $request, ChartOfAccount $chartOfAccount): RedirectResponse
    {
        $chartOfAccount->update($request->validated());

        return $this->backWithRelationSaved($request, 'chartOfAccount', $chartOfAccount->fresh(), 'Conta contábil atualizada.');
    }

    public function destroy(ChartOfAccount $chartOfAccount): RedirectResponse
    {
        return $this->deleteModel($chartOfAccount, 'Conta contábil removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, ChartOfAccount::class, 'Contas contábeis removidas.');
    }
}
