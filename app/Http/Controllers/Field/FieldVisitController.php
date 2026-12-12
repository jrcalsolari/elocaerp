<?php

namespace App\Http\Controllers\Field;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FieldVisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldVisitRequest;
use App\Http\Requests\Field\TransitionFieldVisitRequest;
use App\Models\CommercialDocument;
use App\Models\FieldActivityType;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldVisitListSummaryService;
use App\Services\Field\FieldVisitService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Status\StatusDefinitionJoin;
use App\Support\Tql\FieldVisitTqlFields;
use App\Support\Tql\TqlRelationValues;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldVisitController extends Controller
{
    use BuildsFieldListPage;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql, FieldVisitListSummaryService $summaryService): Response
    {
        $this->authorize('field.visits.view');

        $query = FieldVisit::query()
            ->with([
                'serviceOrder:id,number,type,status',
                'responsibleTechnician.partner:id,name',
                'activityType:id,name,color',
                'address:id,street,city',
            ])
            ->whereNull('archived_at');

        $preset = (string) $request->input('preset', '');
        $fields = TqlRelationValues::enrichFieldVisitFields(FieldVisitTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::FieldVisit);

        $listProps = $this->fieldListPageProps(
            $query,
            $request,
            $tql,
            FieldVisitTqlFields::class,
            ['sequence'],
            [],
            [
                'preset' => $preset !== '' ? $preset : null,
                'technician_id' => $request->input('technician_id'),
                'summary_card' => $request->input('summary_card'),
            ],
            $fields,
        );

        if ($preset !== '' && ! $request->filled('search') && ! $request->filled('tql')) {
            $this->applyVisitListPreset($query, $preset);
        }

        if ($request->filled('technician_id')) {
            $query->where('responsible_technician_id', $request->input('technician_id'));
        }

        $summary = $summaryService->summarize(clone $query);
        $summary['trends'] = $summaryService->trends(clone $query);
        $charts = $summaryService->charts(clone $query);
        $summaryService->applyCardFilter($query, $request->input('summary_card'));

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::FieldVisit),
            [
                'status',
                'scheduled_at',
                'sequence',
                'commercial_document_id',
                'field_activity_type_id',
                'responsible_technician_id',
                'signed_at',
                'created_at',
            ],
            'scheduled_at',
            'asc',
            transformItem: fn (FieldVisit $visit) => $this->presentVisitRow($visit),
        );

        $formOptions = $this->formOptions();

        return Inertia::render('Field/Visits/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'summary' => $summary,
            'charts' => $charts,
            'exportConfig' => [
                'href' => route('field.visits.export'),
                'label' => 'Exportar visitas',
            ],
            'statusEntity' => EntityType::FieldVisit->value,
            'formOptions' => $formOptions,
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldVisit::class,
                fn () => ['record' => null, ...$formOptions],
                fn (FieldVisit $visit) => $this->showModalProps($visit, $formOptions),
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('field.visits.view');

        $filename = 'visitas-campo-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['O.S.', 'Seq.', 'Situação', 'Agendamento', 'Colaborador']);

            FieldVisit::query()
                ->with(['serviceOrder:id,number', 'responsibleTechnician.partner:id,name'])
                ->whereNull('archived_at')
                ->orderBy('scheduled_at')
                ->chunk(200, function ($visits) use ($handle) {
                    foreach ($visits as $visit) {
                        fputcsv($handle, [
                            $visit->serviceOrder?->number,
                            $visit->sequence,
                            $visit->status,
                            $visit->scheduled_at?->toDateTimeString(),
                            $visit->responsibleTechnician?->partner?->name,
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  array<string, mixed>  $formOptions
     * @return array<string, mixed>
     */
    private function showModalProps(FieldVisit $visit, array $formOptions): array
    {
        $visit->load([
            'serviceOrder:id,number',
            'responsibleTechnician.partner:id,name',
            'secondaryTechnicians.partner:id,name',
            'statusEvents',
            'address:id,street,city',
        ]);

        $current = FieldVisitStatus::tryFrom((string) $visit->status);
        $transitions = collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $s) => $s !== $current && ! $s->isTerminal())
            ->map(fn (FieldVisitStatus $s) => $s->value)
            ->values()
            ->all();

        $transitionLabels = collect(StatusDefinitionJoin::labelsFor(EntityType::FieldVisit, $transitions))
            ->map(fn (string $label, string $key) => $label !== $key ? $label : FieldVisitStatus::from($key)->label())
            ->all();

        return [
            'record' => [
                ...$this->presentVisitRow($visit),
                'sla_dispatch_due_at' => $visit->sla_dispatch_due_at?->toIso8601String(),
                'sla_on_site_due_at' => $visit->sla_on_site_due_at?->toIso8601String(),
                'status_events' => $visit->statusEvents->map(fn ($e) => [
                    'id' => $e->id,
                    'from_status' => $e->from_status,
                    'to_status' => $e->to_status,
                    'created_at' => $e->created_at?->toIso8601String(),
                ]),
                'responsible_technician' => $visit->responsibleTechnician,
            ],
            'transitionStatuses' => $transitions,
            'transitionLabels' => $transitionLabels,
            ...$formOptions,
        ];
    }

    public function store(StoreFieldVisitRequest $request, FieldVisitService $service): RedirectResponse
    {
        $this->authorize('field.visits.create');

        $serviceOrder = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->findOrFail($request->validated('commercial_document_id'));

        $service->create($serviceOrder, $request->validated(), $request->user());

        return back()->with('success', 'Visita criada.');
    }

    public function transition(TransitionFieldVisitRequest $request, FieldVisit $fieldVisit, FieldVisitService $service): RedirectResponse
    {
        $this->authorize('field.visits.transition');

        $to = FieldVisitStatus::from($request->validated('status'));
        $service->transition($fieldVisit, $to, $request->user(), false, $request->validated());

        return back()->with('success', 'Situação da visita atualizada.');
    }

    private function applyVisitListPreset(Builder $query, string $preset): void
    {
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $tomorrowEnd = Carbon::tomorrow()->endOfDay();

        $openStatuses = collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $status) => ! $status->isTerminal())
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->all();

        match ($preset) {
            'today_pending' => $query->where(function ($builder) use ($today) {
                $builder->whereDate('scheduled_at', $today)
                    ->orWhere('status', FieldVisitStatus::Pending->value);
            }),
            'today' => $query
                ->whereIn('status', $openStatuses)
                ->whereDate('scheduled_at', $today),
            'overdue' => $query
                ->whereIn('status', $openStatuses)
                ->whereDate('scheduled_at', '<', $today),
            'tomorrow' => $query->whereBetween('scheduled_at', [$tomorrow, $tomorrowEnd]),
            'active' => $query->whereIn('status', [
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ]),
            'impeded' => $query->where('status', FieldVisitStatus::Impeded->value),
            'sla_risk' => $this->applySlaRiskPreset($query, $openStatuses),
            'completed_today' => $query
                ->where('status', FieldVisitStatus::Completed->value)
                ->where(function (Builder $builder) {
                    $builder->whereDate('signed_at', Carbon::today())
                        ->orWhereHas('statusEvents', fn (Builder $inner) => $inner
                            ->where('to_status', FieldVisitStatus::Completed->value)
                            ->whereDate('created_at', Carbon::today()));
                }),
            default => null,
        };
    }

    /**
     * @param  list<string>  $openStatuses
     */
    private function applySlaRiskPreset(Builder $query, array $openStatuses): void
    {
        $query->whereIn('status', $openStatuses);

        if (! app(FieldModuleRegistry::class)->isEnabled('sla')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $threshold = now()->addHours(4);
        $query->where(function (Builder $q) use ($threshold) {
            $q->where(function (Builder $inner) use ($threshold) {
                $inner->whereNotNull('sla_dispatch_due_at')
                    ->where('sla_dispatch_due_at', '<=', $threshold);
            })->orWhere(function (Builder $inner) use ($threshold) {
                $inner->whereNotNull('sla_on_site_due_at')
                    ->where('sla_on_site_due_at', '<=', $threshold);
            });
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function presentVisitRow(FieldVisit $visit): array
    {
        return [
            'id' => $visit->id,
            'sequence' => $visit->sequence,
            'status' => $visit->status,
            'scheduled_at' => $visit->scheduled_at?->toIso8601String(),
            'service_order' => $visit->serviceOrder ? [
                'id' => $visit->serviceOrder->id,
                'number' => $visit->serviceOrder->number,
            ] : null,
            'technician_name' => $visit->responsibleTechnician?->partner?->name,
            'activity_type' => $visit->activityType?->only(['id', 'name', 'color']),
            'address_label' => $visit->address
                ? trim(($visit->address->street ?? '').', '.($visit->address->city ?? ''))
                : null,
            'sla_dispatch_due_at' => $visit->sla_dispatch_due_at?->toIso8601String(),
            'sla_on_site_due_at' => $visit->sla_on_site_due_at?->toIso8601String(),
            'signed_at' => $visit->signed_at?->toIso8601String(),
            'impediment_notes' => $visit->impediment_notes,
            'created_at' => $visit->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'serviceOrders' => CommercialDocument::query()
                ->where('type', CommercialDocumentType::ServiceOrder)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get(['id', 'number']),
            'activityTypes' => FieldActivityType::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'technicians' => FieldTechnician::query()
                ->whereNull('archived_at')
                ->with('partner:id,name')
                ->orderBy('created_at')
                ->get()
                ->map(fn (FieldTechnician $t) => [
                    'id' => $t->id,
                    'name' => $t->partner?->name,
                ]),
        ];
    }
}
