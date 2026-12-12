<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Http\Requests\Field\StoreFieldFormTemplateRequest;
use App\Http\Requests\Field\UpdateFieldFormTemplateRequest;
use App\Models\FieldFormTemplate;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\FieldFormTemplateTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldFormTemplateController extends Controller
{
    use BuildsFieldListPage;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.form_templates.view');

        $query = FieldFormTemplate::query()->whereNull('archived_at');

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldFormTemplateTqlFields::class, ['name']);

        return Inertia::render('Field/FormTemplates/Index', [
            'items' => ListQuery::paginate($query, $request, ['name', 'created_at'], 'name'),
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
            'modalProps' => $this->resolveListModalProps(
                $request,
                FieldFormTemplate::class,
                fn () => ['record' => null],
                fn (FieldFormTemplate $record) => ['record' => $record],
            ),
        ]);
    }

    public function store(StoreFieldFormTemplateRequest $request): RedirectResponse
    {
        $this->authorize('field.form_templates.create');

        FieldFormTemplate::query()->create($request->validated());

        return back()->with('success', 'Formulário criado.');
    }

    public function update(UpdateFieldFormTemplateRequest $request, FieldFormTemplate $fieldFormTemplate): RedirectResponse
    {
        $this->authorize('field.form_templates.update');

        $fieldFormTemplate->update($request->validated());

        return back()->with('success', 'Formulário atualizado.');
    }

    public function archive(FieldFormTemplate $fieldFormTemplate): RedirectResponse
    {
        $this->authorize('field.form_templates.update');

        $fieldFormTemplate->update(['archived_at' => now()]);

        return back()->with('success', 'Formulário arquivado.');
    }
}
