<?php

namespace App\Http\Controllers\Field;

use App\Enums\EntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldExpenseRequest;
use App\Http\Requests\Field\UpdateFieldExpenseRequest;
use App\Models\FieldExpense;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Services\Field\FieldExpenseAllocationResolver;
use App\Services\Field\FieldExpenseService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\FieldExpenseTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldExpenseController extends Controller
{
    use BuildsFieldListPage;
    use ResolvesListModalProps;

    public function __construct(
        private FieldExpenseService $expenseService,
        private FieldExpenseAllocationResolver $allocationResolver,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.expenses.view');

        $query = FieldExpense::query()
            ->with([
                'technician.partner:id,name',
                'visit:id,sequence,commercial_document_id',
                'visit.serviceOrder:id,number',
                'allocations.serviceOrder:id,number',
            ])
            ->orderByDesc('created_at');

        $fields = TqlRelationValues::enrichFieldExpenseFields(FieldExpenseTqlFields::definitions());

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldExpenseTqlFields::class, ['description'], [], [], $fields);

        return Inertia::render('Field/Expenses/Index', [
            'items' => ListQuery::paginate($query, $request, ['status', 'amount', 'description', 'created_at', 'updated_at'], 'created_at', 'desc'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'statusEntity' => EntityType::FieldExpense->value,
            'formOptions' => [
                'technicians' => $this->technicianOptions(),
            ],
            'visitPickerOptions' => $this->visitPickerOptions($request),
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldExpense::class,
                fn () => ['record' => null, 'formOptions' => ['technicians' => $this->technicianOptions()]],
                fn (FieldExpense $record) => [
                    'record' => $record->load([
                        'allocations.serviceOrder:id,number',
                        'allocations.visit:id,sequence',
                        'visit.serviceOrder:id,number',
                    ]),
                    'formOptions' => ['technicians' => $this->technicianOptions()],
                ],
            ),
        ]);
    }

    public function store(StoreFieldExpenseRequest $request): RedirectResponse
    {
        $this->authorize('field.expenses.create');

        $data = $request->validated();
        $allocations = $data['allocations'];
        unset($data['allocations']);

        $this->expenseService->create($data, $allocations);

        return back()->with('success', 'Despesa registrada.');
    }

    public function update(UpdateFieldExpenseRequest $request, FieldExpense $fieldExpense): RedirectResponse
    {
        $this->authorize('field.expenses.update');

        $data = $request->validated();
        $allocations = $data['allocations'];
        unset($data['allocations']);

        $this->expenseService->update($fieldExpense, $data, $allocations);

        return back()->with('success', 'Despesa atualizada.');
    }

    /**
     * @return list<array{id: string, name: string|null}>
     */
    private function technicianOptions(): array
    {
        return FieldTechnician::query()->whereNull('archived_at')->with('partner:id,name')->get()
            ->map(fn (FieldTechnician $t) => ['id' => $t->id, 'name' => $t->partner?->name])
            ->all();
    }

    /**
     * @return list<array{id: string, label: string, candidates: list<array<string, mixed>>}>
     */
    private function visitPickerOptions(Request $request): array
    {
        $technicianId = $request->input('expense_technician_id');
        if (! is_string($technicianId) || $technicianId === '') {
            return [];
        }

        return FieldVisit::query()
            ->whereNull('archived_at')
            ->where(function ($query) use ($technicianId) {
                $query->where('responsible_technician_id', $technicianId)
                    ->orWhereHas('secondaryTechnicians', fn ($q) => $q->where('field_technicians.id', $technicianId));
            })
            ->where('scheduled_at', '>=', now()->subDays(120))
            ->with('serviceOrder:id,number')
            ->orderByDesc('scheduled_at')
            ->limit(80)
            ->get()
            ->map(function (FieldVisit $visit) use ($technicianId) {
                $scheduled = $visit->scheduled_at?->format('d/m/Y H:i') ?? '—';
                $number = $visit->serviceOrder?->number ?? '—';

                return [
                    'id' => $visit->id,
                    'label' => "O.S. {$number} · Visita #{$visit->sequence} · {$scheduled}",
                    'candidates' => $this->allocationResolver->candidatesForVisit($visit, $technicianId),
                ];
            })
            ->all();
    }
}
