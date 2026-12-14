<?php

namespace App\Http\Controllers;

use App\Exceptions\DeletionBlockedException;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\Branch;
use App\Models\PdvRegister;
use App\Services\Fiscal\CertificateA1Service;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Organization\BranchAttendanceService;
use App\Services\Organization\BranchService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Organization\LocationAccess;
use App\Support\Tql\BranchTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BranchController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = BranchTqlFields::definitions();
        $query = Branch::query();
        $filterValues = AppliesEntityListFilters::apply(
            $query,
            $request,
            $fields,
            $tql,
            ['name', 'trade_name', 'document', 'email'],
        );

        return Inertia::render('Branches/Index', [
            'branches' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'trade_name', 'document', 'email', 'phone', 'active', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => BranchTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('branches'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                Branch::class,
                fn () => ['record' => null],
                fn (Branch $branch) => $this->branchEditProps($branch),
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'branches');
    }

    public function store(StoreBranchRequest $request, BranchService $branchService): RedirectResponse
    {
        $branch = $branchService->create($request->validated());

        return $this->redirectWithRelationSaved(
            $request,
            'branch',
            $branch,
            redirect()->route('branches.index')->with('success', 'Filial criada com sucesso.'),
            'Filial criada com sucesso.',
        );
    }

    public function update(UpdateBranchRequest $request, Branch $branch, BranchService $branchService): RedirectResponse
    {
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($branch->id);

        $branch = $branchService->update($branch, $request->validated());

        return $this->redirectWithRelationSaved(
            $request,
            'branch',
            $branch,
            redirect()->route('branches.index')->with('success', 'Filial atualizada com sucesso.'),
            'Filial atualizada com sucesso.',
        );
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($branch->id);

        return $this->deleteModel(
            $branch,
            'Filial excluída com sucesso.',
            fn (Branch $model) => $this->assertBranchCanBeDeleted($model),
            'branch',
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels(
            $request,
            Branch::class,
            'Filiais excluídas com sucesso.',
            fn (Branch $model) => $this->assertBranchCanBeDeleted($model),
            'branch',
        );
    }

    private function assertBranchCanBeDeleted(Branch $branch): void
    {
        if ($branch->is_main) {
            throw new DeletionBlockedException(['a filial matriz não pode ser excluída']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function branchEditProps(Branch $branch): array
    {
        return [
            'record' => $branch,
            'attendance' => app(BranchAttendanceService::class)->serialize($branch),
            'certificateInfo' => app(CertificateA1Service::class)->certificateInfo($branch),
            'cscInfo' => [
                'configured' => filled($branch->csc),
                'csc_id' => $branch->csc_id,
            ],
            'nfceEmissionInfo' => $this->nfceEmissionInfo($branch),
        ];
    }

    /**
     * Decisão de 2026-12-14: NFC-e do PDV por filial. A tela mostra o que falta para ligar.
     *
     * @return array{enabled: bool, can_enable: bool, gaps: list<string>, registers: list<string>}
     */
    private function nfceEmissionInfo(Branch $branch): array
    {
        $gaps = app(FiscalEmissionReadinessService::class)->nfcePdvGaps($branch);

        return [
            'enabled' => (bool) $branch->nfce_emission_enabled,
            'can_enable' => $gaps === [],
            'gaps' => $gaps,
            'registers' => PdvRegister::query()
                ->where('branch_id', $branch->id)
                ->where('active', true)
                ->orderBy('name')
                ->pluck('name')
                ->all(),
        ];
    }
}
