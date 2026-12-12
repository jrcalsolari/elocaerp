<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldRecurrenceRequest;
use App\Http\Requests\Field\UpdateFieldRecurrenceRequest;
use App\Models\FieldActivityType;
use App\Models\FieldRecurrence;
use App\Models\Partner;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\FieldRecurrenceTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldRecurrenceController extends Controller
{
    use BuildsFieldListPage;
    use RequiresFieldModule;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.recurrences.view');
        $this->requireFieldModule('activity_plans');

        $query = FieldRecurrence::query()
            ->with(['partner:id,name', 'activityType:id,name'])
            ->whereNull('archived_at');

        $fields = TqlRelationValues::enrichFieldRecurrenceFields(FieldRecurrenceTqlFields::definitions());

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldRecurrenceTqlFields::class, ['name'], [], [], $fields);

        return Inertia::render('Field/Recurrences/Index', [
            'items' => ListQuery::paginate($query, $request, ['name', 'next_run_on', 'created_at', 'updated_at'], 'name'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'formOptions' => $this->formOptions(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldRecurrence::class,
                fn () => ['record' => null, ...$this->formOptions()],
                fn (FieldRecurrence $record) => ['record' => $record, ...$this->formOptions()],
            ),
        ]);
    }

    public function store(StoreFieldRecurrenceRequest $request): RedirectResponse
    {
        $this->authorize('field.recurrences.create');
        $this->requireFieldModule('activity_plans');

        FieldRecurrence::query()->create($request->validated());

        return back()->with('success', 'Recorrência criada.');
    }

    public function update(UpdateFieldRecurrenceRequest $request, FieldRecurrence $fieldRecurrence): RedirectResponse
    {
        $this->authorize('field.recurrences.update');
        $this->requireFieldModule('activity_plans');

        $fieldRecurrence->update($request->validated());

        return back()->with('success', 'Recorrência atualizada.');
    }

    public function archive(FieldRecurrence $fieldRecurrence): RedirectResponse
    {
        $this->authorize('field.recurrences.update');
        $this->requireFieldModule('activity_plans');

        $fieldRecurrence->update(['archived_at' => now()]);

        return back()->with('success', 'Recorrência arquivada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->limit(200)->get(['id', 'name']),
            'activityTypes' => FieldActivityType::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
