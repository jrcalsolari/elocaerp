<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TicketPriority;
use App\Exceptions\DeletionBlockedException;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreSlaPolicyRequest;
use App\Http\Requests\Settings\UpdateSlaPolicyRequest;
use App\Models\SlaPolicy;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\SlaPolicyTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SlaPolicyController extends Controller
{
    use ExportsCatalogList, HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = SlaPolicyTqlFields::definitions();
        $query = SlaPolicy::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['name']);

        $priorities = collect(TicketPriority::cases())
            ->map(fn (TicketPriority $priority) => [
                'value' => $priority->value,
                'label' => $priority->label(),
            ])
            ->values()
            ->all();

        return Inertia::render('Settings/SlaPolicies/Index', [
            'policies' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'is_default', 'pause_on_waiting', 'use_business_hours', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => SlaPolicyTqlFields::labels(),
            'priorities' => $priorities,
            'defaultTargets' => SlaPolicy::defaultTargets(),
            'exportConfig' => CatalogListExportPresenter::config('settings-sla-policies'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                SlaPolicy::class,
                fn () => [
                    'record' => null,
                    'priorities' => $priorities,
                    'defaultTargets' => SlaPolicy::defaultTargets(),
                    'defaultFieldTargets' => SlaPolicy::defaultFieldTargets(),
                ],
                fn (SlaPolicy $slaPolicy) => [
                    'record' => $slaPolicy,
                    'priorities' => $priorities,
                    'defaultTargets' => SlaPolicy::defaultTargets(),
                    'defaultFieldTargets' => SlaPolicy::defaultFieldTargets(),
                ],
            ),
        ]);
    }

    public function store(StoreSlaPolicyRequest $request): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            SlaPolicy::query()->update(['is_default' => false]);
        }

        SlaPolicy::query()->create($request->validated());

        return back()->with('success', 'Política de SLA criada.');
    }

    public function update(UpdateSlaPolicyRequest $request, SlaPolicy $slaPolicy): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            SlaPolicy::query()
                ->where('id', '!=', $slaPolicy->id)
                ->update(['is_default' => false]);
        }

        $slaPolicy->update($request->validated());

        return back()->with('success', 'Política de SLA atualizada.');
    }

    public function destroy(SlaPolicy $slaPolicy): RedirectResponse
    {
        return $this->deleteModel(
            $slaPolicy,
            'Política de SLA removida.',
            fn (SlaPolicy $policy) => $this->assertSlaPolicyCanBeDeleted($policy),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels(
            $request,
            SlaPolicy::class,
            'Políticas de SLA removidas.',
            fn (SlaPolicy $policy) => $this->assertSlaPolicyCanBeDeleted($policy),
        );
    }

    private function assertSlaPolicyCanBeDeleted(SlaPolicy $policy): void
    {
        if ($policy->is_default) {
            throw new DeletionBlockedException(['a política padrão não pode ser excluída']);
        }

        if ($policy->ticketDetails()->exists()) {
            throw new DeletionBlockedException(['política vinculada a chamados existentes']);
        }
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'settings-sla-policies');
    }
}
