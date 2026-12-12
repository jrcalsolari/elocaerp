<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldTeamRequest;
use App\Http\Requests\Field\UpdateFieldTeamRequest;
use App\Models\FieldTeam;
use App\Models\FieldTechnician;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Import\ImportConfigPresenter;
use App\Support\Tql\FieldTeamTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldTeamController extends Controller
{
    use BuildsFieldListPage;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.teams.view');

        $query = FieldTeam::query()->withCount('technicians')->whereNull('archived_at');

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldTeamTqlFields::class, ['name']);

        return Inertia::render('Field/Teams/Index', [
            'importConfig' => ImportConfigPresenter::config('field-teams'),
            'items' => ListQuery::paginate($query, $request, ['name', 'technicians_count'], 'name'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'formOptions' => $this->options(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldTeam::class,
                fn () => ['record' => null, ...$this->options()],
                fn (FieldTeam $team) => [
                    'record' => $team->load('technicians:id'),
                    ...$this->options(),
                ],
            ),
        ]);
    }

    public function store(StoreFieldTeamRequest $request): RedirectResponse
    {
        $this->authorize('field.teams.create');

        $team = FieldTeam::query()->create($request->safe()->only(['name']));
        $team->technicians()->sync($request->validated('technician_ids', []));

        return back()->with('success', 'Equipe criada.');
    }

    public function update(UpdateFieldTeamRequest $request, FieldTeam $fieldTeam): RedirectResponse
    {
        $this->authorize('field.teams.update');

        $fieldTeam->update($request->safe()->only(['name']));
        $fieldTeam->technicians()->sync($request->validated('technician_ids', []));

        return back()->with('success', 'Equipe atualizada.');
    }

    public function archive(FieldTeam $fieldTeam): RedirectResponse
    {
        $this->authorize('field.teams.update');

        $fieldTeam->update(['archived_at' => now()]);

        return back()->with('success', 'Equipe arquivada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'technicians' => FieldTechnician::query()->whereNull('archived_at')->with('partner:id,name')->get()
                ->map(fn (FieldTechnician $t) => ['id' => $t->id, 'name' => $t->partner?->name]),
        ];
    }
}
