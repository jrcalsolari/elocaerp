<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Operation\StoreReturnRequest;
use App\Models\CommercialDocument;
use App\Models\ReturnEntry;
use App\Models\Warehouse;
use App\Services\Operation\LogisticsDashboard;
use App\Services\Operation\LogisticsServiceOrderGenerator;
use App\Services\Operation\RentalOperationalStatusService;
use App\Services\Operation\ReturnService;
use App\Services\Organization\TenantSettingService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Tql\RentalTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RentalReturnController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithFormRequiredFields;
    use ResolvesListModalProps;

    public function index(
        Request $request,
        SimpleFieldQlService $tql,
        ReturnService $service,
        LogisticsDashboard $dashboard,
        TenantSettingService $tenantSettings,
    ): Response {
        $fields = TqlRelationValues::enrichReturnEntryFields(ReturnEntryTqlFields::definitions());
        $fields['status']['values'] = [
            ['id' => 'scheduled', 'name' => 'Agendado'],
            ['id' => 'pending', 'name' => 'Pendente'],
            ['id' => 'received', 'name' => 'Recebido'],
            ['id' => 'in_inspection', 'name' => 'Em vistoria'],
            ['id' => 'completed', 'name' => 'Concluído'],
            ['id' => 'cancelled', 'name' => 'Cancelado'],
        ];

        $query = ReturnEntry::query()->with([
            'document:id,number,type',
            'document.customer.partner:id,name',
            'shipment:id,status,scheduled_date',
            'warehouse:id,name',
            'items.product:id,name,sku',
        ]);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            ReturnEntryTqlFields::labels(),
        );

        $service->applyListSearch($query, (string) $request->input('search', ''));

        $formLookups = $this->createFormProps();

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::StockReturn),
            ['status', 'origin_document_id', 'predecessor_id', 'warehouse_id', 'occurred_at', 'created_at'],
        );

        return Inertia::render('Operation/RentalReturns/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'dashboard' => $dashboard->returns(),
            'exportConfig' => CatalogListExportPresenter::config('operation-rental-returns'),
            'createFormProps' => $formLookups,
            'serviceOrderLogistics' => $tenantSettings->logisticsServiceOrderSettings(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                ReturnEntry::class,
                fn () => $formLookups,
                fn (ReturnEntry $return) => $this->returnModalProps($return, $formLookups),
            ),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.rental-returns.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/RentalReturns/Create', $this->createFormProps());
    }

    public function generateServiceOrder(
        ReturnEntry $returnEntry,
        LogisticsServiceOrderGenerator $generator,
    ): RedirectResponse {
        $generator->generateForReturnManual($returnEntry);

        return back()->with('success', 'Ordem de serviço gerada.');
    }

    public function store(StoreReturnRequest $request, ReturnService $service): RedirectResponse
    {
        $return = $service->create(array_merge($request->validated(), [
            'status' => $request->input('status', 'pending'),
        ]));

        return $this->redirectWithRelationSaved(
            $request,
            'returnEntry',
            $return,
            redirect()->route('operation.rental-returns.index')->with('success', 'Retorno registrado.'),
            'Retorno registrado.',
        );
    }

    public function destroy(ReturnEntry $returnEntry): RedirectResponse
    {
        return $this->deleteModel($returnEntry, 'Retorno removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, ReturnEntry::class, 'Retornos removidos.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function returnModalProps(ReturnEntry $return, array $formLookups): array
    {
        $generator = app(LogisticsServiceOrderGenerator::class);

        return [
            'record' => $return->load([
                'document:id,number,type',
                'document.customer.partner:id,name',
                'shipment:id,status,scheduled_date',
                'warehouse:id,name',
                'items.product:id,name,sku',
                'items.asset:id,serial_number,asset_tag',
            ]),
            'serviceOrders' => $generator->listGeneratedOrders($return),
            'canGenerateServiceOrder' => $generator->hasPendingManualGeneration($return, 'rental_return'),
            ...$formLookups,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(): array
    {
        $rentalSearchTql = $this->rentalSearchTqlProps(request());

        return array_merge([
            'initialDocumentId' => request('document_id'),
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'rentalSearchTqlSchema' => $rentalSearchTql['tqlSchema'],
            'rentalSearchFieldLabels' => $rentalSearchTql['fieldLabels'],
            'rentalSearchFilters' => $rentalSearchTql['filters'],
        ], $this->formRequiredFieldProps(EntityType::StockReturn, FormRequiredScope::StockReturn));
    }

    public function searchRentals(Request $request, SimpleFieldQlService $tql, RentalOperationalStatusService $operational): JsonResponse
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(RentalTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Rental);

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereNotIn('status', ['cancelled', 'draft', 'completed', 'reversed'])
            ->whereHas('operationalShipments', fn ($builder) => $builder
                ->whereNotIn('status', ['cancelled']))
            ->with(['parties.partner:id,name', 'branch:id,name']);

        TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            RentalTqlFields::labels(),
        );

        $term = trim((string) $request->input('search', ''));

        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('number', 'like', $like)
                    ->orWhereHas('customer.partner', fn ($partner) => $partner->where('name', 'like', $like));
            });
        }

        $paginator = ListQuery::paginate(
            $query,
            $request,
            ['number', 'status', 'branch_id', 'start_date', 'end_date', 'created_at'],
            'created_at',
            'desc',
            10,
        );

        $paginator->through(function (CommercialDocument $rental) use ($operational) {
            if (! $operational->progress($rental)['can_return']) {
                return null;
            }

            $customer = $rental->parties->first(
                fn ($party) => in_array($party->role, ['customer', 'client'], true),
            )?->partner;

            return [
                'id' => $rental->id,
                'number' => $rental->number,
                'start_date' => $rental->start_date?->toDateString(),
                'end_date' => $rental->end_date?->toDateString(),
                'status' => $rental->status instanceof CommercialDocumentStatus
                    ? $rental->status->value
                    : (string) $rental->status,
                'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name] : null,
                'branch' => $rental->branch ? ['id' => $rental->branch->id, 'name' => $rental->branch->name] : null,
                'returnable_count' => count($operational->returnableItems($rental)),
            ];
        });

        $filtered = $paginator->getCollection()->filter()->values();
        $paginator->setCollection($filtered);

        return response()->json($paginator);
    }

    /**
     * @return array{tqlSchema: array, fieldLabels: array<string, string>, filters: array<string, mixed>}
     */
    protected function rentalSearchTqlProps(Request $request): array
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(RentalTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Rental);

        return [
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => RentalTqlFields::labels(),
            'filters' => ListQuery::filters($request, [
                'search' => $request->string('search')->toString(),
                'tql' => $request->string('tql')->toString(),
            ]),
        ];
    }

    public function lookupRental(Request $request, ReturnService $service): JsonResponse
    {
        $rentalId = $request->input('id') ?? $request->input('commercial_document_id');

        if (! $rentalId) {
            return response()->json(['found' => false]);
        }

        $rental = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->find($rentalId);

        if ($rental === null) {
            return response()->json(['found' => false]);
        }

        $payload = $service->serializeRentalForLookup($rental);

        if ($payload === null) {
            return response()->json([
                'found' => true,
                'rental' => null,
                'message' => 'Não há itens em posse do cliente para esta locação.',
            ]);
        }

        return response()->json([
            'found' => true,
            'rental' => $payload,
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-rental-returns');
    }
}
