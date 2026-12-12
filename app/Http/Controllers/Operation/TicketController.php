<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\TicketOccurrenceVisibility;
use App\Enums\TicketStatus;
use App\Events\Realtime\TicketOccurrenceAdded;
use App\Events\Realtime\TicketUpdated;
use App\Http\Controllers\Concerns\AuthorizesTickets;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Operation\AssignTicketRequest;
use App\Http\Requests\Operation\StoreTicketOccurrenceRequest;
use App\Http\Requests\Operation\StoreTicketRequest;
use App\Http\Requests\Operation\TransitionTicketRequest;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\User;
use App\Services\Operation\BranchAttendanceCalendar;
use App\Services\Operation\SlaCalculator;
use App\Services\Operation\TicketDashboard;
use App\Services\Operation\TicketService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelCancellation;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Tql\TicketTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    use AuthorizesTickets, ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelCancellation;
    use HandlesModelDeletion;
    use InteractsWithFormRequiredFields;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql, TicketDashboard $dashboard): Response
    {
        $this->authorizeTicket('viewAny');
        $fields = TqlRelationValues::enrichCommercialDocumentFields(TicketTqlFields::definitions());
        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->with([
                'parties.partner:id,name',
                'parent:id,number',
                'asset:id,asset_tag,serial_number',
                'branch:id,name',
                'ticketDetails',
            ])
            ->withCount(['attachments as opening_attachments_count' => fn ($q) => $q->where('collection', 'opening')]);

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            TicketTqlFields::labels(),
        );

        $panel = $dashboard->present();
        $this->applySlaCardFilter($query, $request->input('sla_card'));

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Ticket),
            ['status', 'number', 'branch_id', 'issue_date', 'created_at'],
            transformItem: fn (CommercialDocument $ticket) => $this->presentTicketListRow($ticket),
        );

        return Inertia::render('Operation/Tickets/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'sla_card' => $request->input('sla_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('operation-tickets'),
            'stats' => $panel['stats'],
            'dashboard' => $panel['dashboard'],
            'createFormProps' => $this->createFormProps(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                CommercialDocument::class,
                fn () => $this->createFormProps(),
                fn (CommercialDocument $ticket) => $this->showPayload($ticket),
            ),
        ]);
    }

    public function store(StoreTicketRequest $request, TicketService $service): RedirectResponse
    {
        $this->authorizeTicket('create');
        $files = array_values(array_filter(
            (array) $request->file('files', []),
            fn ($f) => $f !== null,
        ));

        $ticket = $service->create($request->validated(), $files);

        $this->broadcastTicket($ticket);

        return $this->redirectWithRelationSaved(
            $request,
            'ticket',
            $ticket,
            redirect()->route('operation.tickets.index')->with('success', 'Chamado aberto.'),
            'Chamado aberto.',
        );
    }

    public function show(CommercialDocument $commercialDocument): Response
    {
        $this->assertTicket($commercialDocument);
        $this->authorizeTicket('view', $commercialDocument);

        return Inertia::render('Operation/Tickets/Show', $this->showPayload($commercialDocument));
    }

    public function transition(
        CommercialDocument $commercialDocument,
        TransitionTicketRequest $request,
        TicketService $service,
    ): RedirectResponse {
        $this->assertTicket($commercialDocument);
        $this->authorizeTicket('update', $commercialDocument);

        $ticket = $service->transition(
            $commercialDocument,
            TicketStatus::from($request->validated('status')),
            $request->user()?->id,
        );

        $this->broadcastTicket($ticket);

        return back()->with('success', 'Situação atualizada.');
    }

    public function assign(
        CommercialDocument $commercialDocument,
        AssignTicketRequest $request,
        TicketService $service,
    ): RedirectResponse {
        $this->assertTicket($commercialDocument);
        $this->authorizeTicket('assign', $commercialDocument);

        $ticket = $service->assign(
            $commercialDocument,
            $request->validated('assigned_to'),
            $request->user()?->id,
        );

        $this->broadcastTicket($ticket);

        return back()->with('success', 'Responsável atualizado.');
    }

    public function storeOccurrence(
        CommercialDocument $commercialDocument,
        StoreTicketOccurrenceRequest $request,
        TicketService $service,
    ): RedirectResponse {
        $this->assertTicket($commercialDocument);
        $this->authorizeTicket('update', $commercialDocument);

        $files = array_values(array_filter(
            (array) $request->file('files', []),
            fn ($f) => $f !== null,
        ));

        $visibility = TicketOccurrenceVisibility::from(
            $request->validated('visibility') ?? TicketOccurrenceVisibility::Internal->value,
        );

        $occurrence = $service->addOccurrence(
            $commercialDocument,
            $request->validated('body'),
            $visibility,
            $files,
            $request->user()?->id,
        );

        $this->broadcastOccurrence($commercialDocument, $occurrence->toArray());
        $this->broadcastTicket($commercialDocument->fresh(['ticketDetails']));

        return back()->with('success', 'Ocorrência registrada.');
    }

    public function convertToServiceOrder(
        CommercialDocument $commercialDocument,
        TicketService $service,
        Request $request,
    ): RedirectResponse {
        $this->assertTicket($commercialDocument);
        $this->authorizeTicket('update', $commercialDocument);

        $order = $service->convertToServiceOrder($commercialDocument, $request->user()?->id);

        $this->broadcastTicket($commercialDocument->fresh(['ticketDetails', 'serviceOrderChild']));

        return redirect()
            ->route('operation.tickets.index')
            ->with('workspace_modal', [
                'type' => 'show',
                'recordId' => $commercialDocument->id,
                'data' => [],
            ])
            ->with('success', "O.S. {$order->number} gerada.");
    }

    public function cancel(CommercialDocument $commercialDocument): RedirectResponse
    {
        $this->assertTicket($commercialDocument);
        $this->authorizeTicket('update', $commercialDocument);

        return $this->cancelModel($commercialDocument, 'Chamado cancelado.');
    }

    public function bulkCancel(BulkDestroyRequest $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('tickets.update'), 403);

        $models = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkCancelCollection($models, 'Chamados cancelados.');
    }

    public function destroy(CommercialDocument $commercialDocument): RedirectResponse
    {
        return $this->cancel($commercialDocument);
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkCancel($request);
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(): array
    {
        $mainBranch = Branch::query()->where('is_main', true)->where('active', true)->first()
            ?? Branch::query()->where('active', true)->orderBy('name')->first();

        return array_merge([
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'defaultBranchId' => $mainBranch?->id,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
        ], $this->formRequiredFieldProps(EntityType::Ticket, FormRequiredScope::Ticket));
    }

    /**
     * @return array<string, mixed>
     */
    protected function showPayload(CommercialDocument $ticket): array
    {
        $this->assertTicket($ticket);

        $ticket->load([
            'parties.partner',
            'parent',
            'asset.product',
            'branch.attendanceWindows',
            'branch.holidays',
            'ticketDetails',
            'ticketOccurrences.attachments',
            'stageIntervals',
            'serviceOrderChild',
            'items.product',
        ]);

        $calendar = app(BranchAttendanceCalendar::class);
        $sla = app(SlaCalculator::class);
        $service = app(TicketService::class);

        $branch = $ticket->branch ?? Branch::query()->find($ticket->branch_id);
        $details = $ticket->ticketDetails;

        $related = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('id', '!=', $ticket->id)
            ->where(function ($q) use ($ticket) {
                if ($ticket->asset_id) {
                    $q->where('asset_id', $ticket->asset_id);
                }
                $partnerId = $ticket->parties->firstWhere('role', 'customer')?->partner_id
                    ?? $ticket->parties->firstWhere('role', 'client')?->partner_id;
                if ($partnerId) {
                    $q->orWhereHas('parties', fn ($p) => $p->where('partner_id', $partnerId));
                }
            })
            ->latest()
            ->limit(10)
            ->get(['id', 'number', 'status', 'created_at']);

        return [
            'ticket' => $ticket,
            'sla' => $details && $branch ? [
                'first_response' => $sla->firstResponseState($ticket, $details, $branch),
                'resolution' => $sla->resolutionState($ticket, $details, $branch),
                'first_response_due_at' => $details->first_response_due_at?->toIso8601String(),
                'resolution_due_at' => $details->resolution_due_at?->toIso8601String(),
                'first_responded_at' => $details->first_responded_at?->toIso8601String(),
            ] : null,
            'stageBreakdown' => $service->stageBreakdown($ticket),
            'unifiedAttachments' => $service->unifiedAttachments($ticket),
            'attendanceToday' => $branch ? $calendar->todaySummary($branch) : null,
            'relatedTickets' => $related,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            ...$this->createFormProps(),
        ];
    }

    /**
     * @return array<string, int>
     */
    protected function applySlaCardFilter($query, ?string $card): void
    {
        if (! in_array($card, ['open', 'waiting', 'at_risk', 'breached'], true)) {
            return;
        }

        if ($card === 'open') {
            $query->whereIn('status', [
                TicketStatus::Open->value,
                TicketStatus::InProgress->value,
            ]);

            return;
        }

        if ($card === 'waiting') {
            $query->where('status', TicketStatus::Waiting->value);

            return;
        }

        $ids = $this->ticketIdsWithSlaState($card);

        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('id', $ids);
    }

    /**
     * @return list<string>
     */
    protected function ticketIdsWithSlaState(string $state): array
    {
        $sla = app(SlaCalculator::class);
        $ids = [];

        $tickets = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereNotIn('status', [
                TicketStatus::Closed->value,
                TicketStatus::Cancelled->value,
            ])
            ->with(['branch.attendanceWindows', 'branch.holidays', 'ticketDetails'])
            ->get(['id', 'status', 'branch_id', 'created_at']);

        foreach ($tickets as $ticket) {
            $details = $ticket->ticketDetails;
            $branch = $ticket->branch;

            if (! $details || ! $branch) {
                continue;
            }

            if ($sla->aggregateState($ticket, $details, $branch) === $state) {
                $ids[] = $ticket->id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentTicketListRow(CommercialDocument $ticket): array
    {
        $ticket->loadMissing([
            'parties.partner:id,name',
            'parent:id,number',
            'asset:id,asset_tag,serial_number',
            'branch:id,name',
            'ticketDetails',
        ]);

        $payload = $ticket->toArray();
        $details = $ticket->ticketDetails;
        $branch = $ticket->branch;

        $payload['sla_state'] = ($details && $branch)
            ? app(SlaCalculator::class)->aggregateState($ticket, $details, $branch)
            : null;

        return $payload;
    }

    protected function assertTicket(CommercialDocument $document): void
    {
        abort_unless($document->type === CommercialDocumentType::Ticket, 404);
    }

    protected function broadcastTicket(CommercialDocument $ticket): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        TicketUpdated::dispatch(
            (string) tenant('id'),
            (string) $ticket->id,
            [
                'id' => $ticket->id,
                'number' => $ticket->number,
                'status' => $ticket->status,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $occurrence
     */
    protected function broadcastOccurrence(CommercialDocument $ticket, array $occurrence): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        TicketOccurrenceAdded::dispatch(
            (string) tenant('id'),
            (string) $ticket->id,
            $occurrence,
        );
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-tickets');
    }
}
