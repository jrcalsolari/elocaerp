<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Field\Concerns\BuildsFieldListPage;
use App\Models\CommercialDocument;
use App\Models\FieldPublicLink;
use App\Services\Field\FieldPublicLinkService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Tql\FieldPublicLinkTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldPublicLinkAdminController extends Controller
{
    use BuildsFieldListPage;
    use RequiresFieldModule;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('field.settings.manage');

        $query = FieldPublicLink::query()->orderByDesc('created_at');

        $fields = TqlRelationValues::enrichFieldPublicLinkFields(FieldPublicLinkTqlFields::definitions());

        $listProps = $this->fieldListPageProps($query, $request, $tql, FieldPublicLinkTqlFields::class, ['token'], [], [], $fields);

        $items = ListQuery::paginate($query, $request, ['purpose', 'expires_at', 'created_at'], 'created_at', 'desc');
        $items->through(fn (FieldPublicLink $link) => [
            'id' => $link->id,
            'purpose' => $link->purpose,
            'token' => $link->token,
            'url' => route('field.public.show', $link->token),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'created_at' => $link->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Field/Settings/PublicLinks', [
            'items' => $items,
            'filters' => $listProps['filters'],
            'tqlSchema' => $listProps['tqlSchema'],
            'fieldLabels' => $listProps['fieldLabels'],
        ]);
    }

    public function store(Request $request, FieldPublicLinkService $service): RedirectResponse
    {
        $this->authorize('field.settings.manage');

        $data = $request->validate([
            'purpose' => ['required', 'in:service_request,tracking,signature,quotation'],
            'commercial_document_id' => ['nullable', 'uuid', 'exists:commercial_documents,id'],
        ]);

        $linkable = isset($data['commercial_document_id'])
            ? CommercialDocument::query()->findOrFail($data['commercial_document_id'])
            : CommercialDocument::query()->where('type', 'service_order')->latest()->first();

        if ($linkable === null) {
            return back()->withErrors(['commercial_document_id' => 'Informe uma O.S. para vincular o link.']);
        }

        if ($data['purpose'] === 'service_request') {
            $this->requireFieldModule('service_request');
        }

        $service->create($linkable, $data['purpose'], now()->addMonths(6));

        return back()->with('success', 'Link público gerado.');
    }
}
