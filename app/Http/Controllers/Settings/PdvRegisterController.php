<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StorePdvRegisterRequest;
use App\Http\Requests\Settings\UpdatePdvRegisterRequest;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\PdvRegister;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Organization\LocationAccess;
use App\Support\Tql\PdvRegisterTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PdvRegisterController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = PdvRegisterTqlFields::definitionsWithLookups();

        $query = PdvRegister::query()->with(['branch', 'financialAccount']);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PdvRegisterTqlFields::labels(),
            ['name', 'code'],
        );

        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $financialAccounts = FinancialAccount::query()
            ->where('active', true)
            ->where('type', 'cash')
            ->orderBy('name')
            ->get(['id', 'name', 'type']);

        return Inertia::render('Settings/PdvRegisters/Index', [
            'registers' => ListQuery::paginate($query, $request, ['name', 'code', 'active', 'created_at'], 'name', 'asc'),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('pdv-registers'),
            'branches' => $branches,
            'financialAccounts' => $financialAccounts,
            'modalProps' => $this->resolveListModalProps(
                $request,
                PdvRegister::class,
                fn () => ['record' => null, 'branches' => $branches, 'financialAccounts' => $financialAccounts],
                fn (PdvRegister $register) => [
                    'record' => $register->load(['branch', 'financialAccount']),
                    'branches' => $branches,
                    'financialAccounts' => $financialAccounts,
                ],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'pdv-registers');
    }

    public function store(StorePdvRegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($validated['branch_id'] ?? null);

        $record = PdvRegister::query()->create($validated);

        return $this->backWithRelationSaved($request, 'pdvRegister', $record, 'Caixa PDV cadastrado.');
    }

    public function update(UpdatePdvRegisterRequest $request, PdvRegister $pdvRegister): RedirectResponse
    {
        $access = LocationAccess::resolveForAuthenticatedUser();
        $access->assertCanAccessBranch($pdvRegister->branch_id);

        $validated = $request->validated();
        $access->assertCanAccessBranch($validated['branch_id'] ?? $pdvRegister->branch_id);

        $pdvRegister->update($validated);

        return $this->backWithRelationSaved($request, 'pdvRegister', $pdvRegister->fresh(), 'Caixa PDV atualizado.');
    }

    public function destroy(PdvRegister $pdvRegister): RedirectResponse
    {
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($pdvRegister->branch_id);

        if ($pdvRegister->sessions()->where('status', 'open')->exists()) {
            return back()->with('error', 'Não é possível excluir um caixa com turno aberto.');
        }

        return $this->deleteModel($pdvRegister, 'Caixa PDV removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, PdvRegister::class, 'Caixas PDV removidos.');
    }
}
