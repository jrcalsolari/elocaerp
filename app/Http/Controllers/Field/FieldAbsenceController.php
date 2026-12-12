<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldAbsenceRequest;
use App\Models\FieldAbsence;
use App\Models\FieldTechnician;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Tql\FieldAbsenceTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldAbsenceController extends Controller
{
    use BuildsFieldListPage;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.technicians.view');

        $query = FieldAbsence::query()
            ->with('technician.partner:id,name')
            ->orderByDesc('starts_at');

        $fields = TqlRelationValues::enrichFieldAbsenceFields(FieldAbsenceTqlFields::definitions());

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldAbsenceTqlFields::class, ['reason'], [], [], $fields);

        return Inertia::render('Field/Absences/Index', [
            'items' => ListQuery::paginate($query, $request, ['starts_at', 'ends_at', 'created_at'], 'starts_at', 'desc'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'technicians' => FieldTechnician::query()->whereNull('archived_at')->with('partner:id,name')->get()
                ->map(fn (FieldTechnician $t) => ['id' => $t->id, 'name' => $t->partner?->name]),
        ]);
    }

    public function store(StoreFieldAbsenceRequest $request): RedirectResponse
    {
        $this->authorize('field.technicians.update');

        FieldAbsence::query()->create($request->validated());

        return back()->with('success', 'Ausência registrada.');
    }

    public function destroy(FieldAbsence $fieldAbsence): RedirectResponse
    {
        $this->authorize('field.technicians.update');

        $fieldAbsence->delete();

        return back()->with('success', 'Ausência removida.');
    }
}
