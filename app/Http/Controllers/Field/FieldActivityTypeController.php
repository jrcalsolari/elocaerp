<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldActivityTypeRequest;
use App\Http\Requests\Field\UpdateFieldActivityTypeRequest;
use App\Models\FieldActivityType;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Import\ImportConfigPresenter;
use App\Support\Tql\FieldActivityTypeTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldActivityTypeController extends Controller
{
    use BuildsFieldListPage;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.activity_types.view');

        $query = FieldActivityType::query()->whereNull('archived_at');

        if ($request->boolean('include_archived')) {
            $query = FieldActivityType::query();
        }

        $listProps = $this->fieldListPageProps(
            $query,
            $request,
            $tql,
            FieldActivityTypeTqlFields::class,
            ['name'],
            [],
            ['include_archived' => $request->boolean('include_archived')],
        );

        return Inertia::render('Field/ActivityTypes/Index', [
            'importConfig' => ImportConfigPresenter::config('field-activity-types'),
            'items' => ListQuery::paginate($query, $request, ['name', 'color', 'default_duration_minutes', 'created_at'], 'name'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldActivityType::class,
                fn () => ['record' => null],
                fn (FieldActivityType $record) => ['record' => $record],
            ),
        ]);
    }

    public function store(StoreFieldActivityTypeRequest $request): RedirectResponse
    {
        $this->authorize('field.activity_types.create');

        FieldActivityType::query()->create($request->validated());

        return back()->with('success', 'Tipo de atividade criado.');
    }

    public function update(UpdateFieldActivityTypeRequest $request, FieldActivityType $fieldActivityType): RedirectResponse
    {
        $this->authorize('field.activity_types.update');

        $fieldActivityType->update($request->validated());

        return back()->with('success', 'Tipo de atividade atualizado.');
    }

    public function archive(FieldActivityType $fieldActivityType): RedirectResponse
    {
        $this->authorize('field.activity_types.update');

        $fieldActivityType->update(['archived_at' => now()]);

        return back()->with('success', 'Tipo de atividade arquivado.');
    }
}
