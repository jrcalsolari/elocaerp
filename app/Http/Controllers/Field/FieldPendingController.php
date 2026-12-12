<?php

namespace App\Http\Controllers\Field;

use App\Enums\EntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldPendingRequest;
use App\Http\Requests\Field\UpdateFieldPendingRequest;
use App\Models\FieldPending;
use App\Services\Field\FieldPendingService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\FieldPendingTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldPendingController extends Controller
{
    use BuildsFieldListPage;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.pendings.view');

        $query = FieldPending::query()
            ->with(['serviceOrder:id,number', 'visit:id,sequence', 'asset:id,asset_tag,serial_number'])
            ->orderByDesc('created_at');

        $fields = TqlRelationValues::enrichFieldPendingFields(FieldPendingTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::FieldPending);

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldPendingTqlFields::class, ['title', 'description'], [], [], $fields);

        return Inertia::render('Field/Pendings/Index', [
            'items' => ListQuery::paginate($query, $request, ['title', 'status', 'due_at', 'resolved_at', 'created_at'], 'created_at', 'desc'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'statusEntity' => EntityType::FieldPending->value,
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldPending::class,
                fn () => ['record' => null],
                fn (FieldPending $record) => ['record' => $record],
            ),
        ]);
    }

    public function store(StoreFieldPendingRequest $request): RedirectResponse
    {
        $this->authorize('field.pendings.create');

        FieldPending::query()->create($request->validated());

        return back()->with('success', 'Pendência registrada.');
    }

    public function update(UpdateFieldPendingRequest $request, FieldPending $fieldPending): RedirectResponse
    {
        $this->authorize('field.pendings.update');

        $fieldPending->update($request->validated());

        return back()->with('success', 'Pendência atualizada.');
    }

    public function resolve(FieldPending $fieldPending, FieldPendingService $service): RedirectResponse
    {
        $this->authorize('field.pendings.update');

        $service->resolve($fieldPending);

        return back()->with('success', 'Pendência resolvida.');
    }
}
