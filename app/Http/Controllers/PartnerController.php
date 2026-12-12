<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartnerPages;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Partner\StorePartnerRequest;
use App\Http\Requests\Partner\UpdatePartnerRequest;
use App\Models\Partner;
use App\Services\CustomField\CustomFieldService;
use App\Services\Partner\PartnerService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithPartnerPages;

    public function __construct()
    {
        $this->authorizeResource(Partner::class, 'partner');
    }

    public function index(Request $request, SimpleFieldQlService $tql, CustomFieldService $customFields, StatusService $statuses, PartnerService $service): Response
    {
        $fields = TqlRelationValues::enrichPartnerFields(
            $customFields->injectTqlFields('partner', PartnerTqlFields::definitions()),
        );

        $query = $service->queryAll();
        $filterValues = AppliesEntityListFilters::apply(
            $query,
            $request,
            $fields,
            $tql,
            ['name', 'email', 'document', 'phone', 'whatsapp'],
            ['document_digits', 'phone_digits', 'whatsapp_digits'],
        );

        $valueSummary = ListMoneySummary::make(clone $query, [
            'credit_limit' => 'Limite de crédito',
        ], 'parceiros');

        return Inertia::render('Partners/Index', [
            'partners' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'email', 'document', 'legal_name', 'phone', 'trade_name', 'status', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => $customFields->mergeTqlLabels('partner', PartnerTqlFields::labels()),
            'partnerFormProps' => $this->partnerFormProps($customFields, $statuses),
            'modalProps' => $this->resolveModalProps($request, $customFields, $statuses),
            'valueSummary' => $valueSummary,
            'exportConfig' => CatalogListExportPresenter::config('partners'),
        ]);
    }

    public function create(CustomFieldService $customFields, StatusService $statuses): Response
    {
        return Inertia::render('Partners/Create', $this->partnerFormProps($customFields, $statuses));
    }

    public function store(StorePartnerRequest $request, PartnerService $service): RedirectResponse
    {
        $partner = $service->create($request->validated());
        $entityKey = $request->input('_relation_entity', 'partner');

        $message = $partner->wasRecentlyCreated
            ? 'Parceiro criado com sucesso.'
            : "Papel adicionado ao cadastro existente de {$partner->name}.";

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $partner,
            redirect()->route('partners.index')->with('success', $message),
            $message,
        );
    }

    public function show(Partner $partner, PartnerService $service): Response
    {
        $this->loadPartnerFieldLocations($partner);
        $partner->load(['contacts', 'roles', 'bankAccounts', 'comments', 'partnerOrigin', 'partnerClassification', 'attachments']);

        $activities = Activity::query()
            ->where('subject_type', Partner::class)
            ->where('subject_id', $partner->id)
            ->latest()
            ->limit(20)
            ->get(['id', 'description', 'properties', 'created_at', 'causer_id']);

        return Inertia::render('Partners/Show', [
            'partner' => $partner,
            'duplicates' => $service->detectDuplicates($partner)->values(),
            'activities' => $activities,
            'canManageFieldLocations' => auth()->user()?->can('update', $partner) ?? false,
        ]);
    }

    public function edit(Partner $partner, CustomFieldService $customFields, StatusService $statuses): Response
    {
        $partner->load(['contacts', 'addresses', 'roles', 'bankAccounts', 'partnerOrigin', 'partnerClassification', 'attachments']);

        return Inertia::render('Partners/Edit', [
            'partner' => $partner,
            'attachments' => $partner->attachments,
            ...$this->partnerFormProps($customFields, $statuses),
        ]);
    }

    public function update(UpdatePartnerRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        $service->update($partner, $request->validated());
        $entityKey = $request->input('_relation_entity', 'partner');

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $partner->fresh(),
            redirect()->route('partners.index')->with('success', 'Parceiro atualizado com sucesso.'),
            'Parceiro atualizado com sucesso.',
        );
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        return $this->deleteModel(
            $partner,
            'Parceiro excluído com sucesso.',
            successRedirect: redirect()->route('partners.index'),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, Partner::class, 'Parceiros excluídos com sucesso.');
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'partners');
    }

    public function duplicates(Partner $partner, PartnerService $service): Response
    {
        $this->loadPartnerFieldLocations($partner);
        $partner->load(['contacts', 'roles', 'bankAccounts', 'comments']);

        return Inertia::render('Partners/Show', [
            'partner' => $partner,
            'duplicates' => $service->detectDuplicates($partner)->values(),
            'activities' => [],
            'focusDuplicates' => true,
            'canManageFieldLocations' => auth()->user()?->can('update', $partner) ?? false,
        ]);
    }

    public function merge(Partner $partner, Partner $duplicate, PartnerService $service): RedirectResponse
    {
        abort_if($duplicate->id === $partner->id, 422);
        abort_if($duplicate->merged_into_id !== null, 422);

        $service->merge($partner, $duplicate);

        return redirect()
            ->route('partners.show', $partner)
            ->with('success', 'Parceiro duplicado mesclado com sucesso.');
    }
}
