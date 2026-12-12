<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StorePaymentMethodRequest;
use App\Http\Requests\Settings\UpdatePaymentMethodRequest;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\PaymentMethodTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentMethodController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = PaymentMethodTqlFields::definitions();

        $query = PaymentMethod::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['name']);

        return Inertia::render('Settings/PaymentMethods/Index', [
            'paymentMethods' => ListQuery::paginate($query, $request, ['name', 'type', 'active', 'created_at'], 'name', 'asc'),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => PaymentMethodTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('payment-methods'),
            'financialAccounts' => FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'modalProps' => $this->resolveListModalProps(
                $request,
                PaymentMethod::class,
                fn () => ['record' => null, 'financialAccounts' => FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name'])],
                fn (PaymentMethod $paymentMethod) => ['record' => $paymentMethod, 'financialAccounts' => FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name'])],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'payment-methods');
    }

    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        $record = PaymentMethod::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'paymentMethod', $record, 'Forma de pagamento criada.');
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->update($request->validated());

        return $this->backWithRelationSaved($request, 'paymentMethod', $paymentMethod->fresh(), 'Forma de pagamento atualizada.');
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        return $this->deleteModel($paymentMethod, 'Forma de pagamento removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, PaymentMethod::class, 'Formas de pagamento removidas.');
    }
}
