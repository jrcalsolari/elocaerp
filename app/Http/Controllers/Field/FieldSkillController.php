<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldSkillRequest;
use App\Models\FieldSkill;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Import\ImportConfigPresenter;
use App\Support\Tql\FieldSkillTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldSkillController extends Controller
{
    use BuildsFieldListPage;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.skills.view');

        $query = FieldSkill::query()->whereNull('archived_at');

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldSkillTqlFields::class, ['name']);

        return Inertia::render('Field/Skills/Index', [
            'importConfig' => ImportConfigPresenter::config('field-skills'),
            'items' => ListQuery::paginate($query, $request, ['name'], 'name'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
        ]);
    }

    public function store(StoreFieldSkillRequest $request): RedirectResponse
    {
        $this->authorize('field.skills.create');

        FieldSkill::query()->create($request->validated());

        return back()->with('success', 'Habilidade criada.');
    }

    public function archive(FieldSkill $fieldSkill): RedirectResponse
    {
        $this->authorize('field.skills.update');

        $fieldSkill->update(['archived_at' => now()]);

        return back()->with('success', 'Habilidade arquivada.');
    }
}
