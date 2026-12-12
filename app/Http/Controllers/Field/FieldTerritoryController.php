<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldTerritoryRequest;
use App\Models\FieldTerritory;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Import\ImportConfigPresenter;
use App\Support\Tql\FieldTerritoryTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldTerritoryController extends Controller
{
    use BuildsFieldListPage;
    use RequiresFieldModule;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.technicians.view');
        $this->requireFieldModule('territories');

        $query = FieldTerritory::query()->whereNull('archived_at')->orderBy('name');

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldTerritoryTqlFields::class, ['name']);

        return Inertia::render('Field/Territories/Index', [
            'importConfig' => ImportConfigPresenter::config('field-territories'),
            'items' => ListQuery::paginate($query, $request, ['name'], 'name'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
        ]);
    }

    public function store(StoreFieldTerritoryRequest $request): RedirectResponse
    {
        $this->authorize('field.technicians.create');
        $this->requireFieldModule('territories');

        FieldTerritory::query()->create($request->validated());

        return back()->with('success', 'Território criado.');
    }

    public function archive(FieldTerritory $fieldTerritory): RedirectResponse
    {
        $this->authorize('field.technicians.update');
        $this->requireFieldModule('territories');

        $fieldTerritory->update(['archived_at' => now()]);

        return back()->with('success', 'Território arquivado.');
    }
}
