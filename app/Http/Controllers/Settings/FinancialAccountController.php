<?php

namespace App\Http\Controllers\Settings;

use App\Cnab\BankCapabilityRegistry;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreFinancialAccountRequest;
use App\Http\Requests\Settings\UpdateFinancialAccountRequest;
use App\Models\FinancialAccount;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\FinancialAccountTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialAccountController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = FinancialAccountTqlFields::definitions();

        $query = FinancialAccount::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['name', 'bank_code', 'agency', 'account_number']);

        $valueSummary = ListMoneySummary::make(clone $query, [
            'balance' => 'Saldo',
        ], 'contas');

        return Inertia::render('Settings/FinancialAccounts/Index', [
            'financialAccounts' => ListQuery::paginate($query, $request, ['name', 'type', 'active', 'created_at'], 'name', 'asc'),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => FinancialAccountTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('financial-accounts'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                FinancialAccount::class,
                fn () => ['record' => null],
                fn (FinancialAccount $financialAccount) => ['record' => $financialAccount],
            ),
            'bankCapabilities' => array_values(BankCapabilityRegistry::all()),
            'valueSummary' => $valueSummary,
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'financial-accounts');
    }

    public function store(StoreFinancialAccountRequest $request): RedirectResponse
    {
        $record = FinancialAccount::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'financialAccount', $record, 'Conta financeira criada.');
    }

    public function update(UpdateFinancialAccountRequest $request, FinancialAccount $financialAccount): RedirectResponse
    {
        $financialAccount->update($request->validated());

        return $this->backWithRelationSaved($request, 'financialAccount', $financialAccount->fresh(), 'Conta financeira atualizada.');
    }

    public function destroy(FinancialAccount $financialAccount): RedirectResponse
    {
        return $this->deleteModel($financialAccount, 'Conta financeira removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, FinancialAccount::class, 'Contas financeiras removidas.');
    }
}
