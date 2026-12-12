<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Controllers\Settings\Concerns\ValidatesUniqueLookupName;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\ContactType;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactTypeController extends Controller
{
    use DestroysLookupItem;
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use RendersLookupIndex;
    use ValidatesUniqueLookupName;

    private const FIELDS = [
        ['key' => 'name', 'label' => 'Nome', 'required' => true],
    ];

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderLookupIndex(
            $request,
            $tql,
            ContactType::class,
            'Tipos de contato',
            'tipo de contato',
            self::FIELDS,
            [
                'store' => 'settings.contact-types.store',
                'update' => 'settings.contact-types.update',
                'destroy' => 'settings.contact-types.destroy',
                'bulkDestroy' => 'settings.contact-types.bulk-destroy',
            ],
            ['name', 'active', 'created_at'],
            'contact-types',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'contact-types');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('contact_types'),
            'active' => ['boolean'],
        ]);
        $record = ContactType::query()->create($validated);

        return $this->backWithRelationSaved($request, 'contactType', $record, 'Tipo de contato criado.');
    }

    public function update(Request $request, ContactType $contactType): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('contact_types', $contactType->id, false),
            'active' => ['boolean'],
        ]);
        $contactType->update($validated);

        return $this->backWithRelationSaved($request, 'contactType', $contactType->fresh(), 'Tipo de contato atualizado.');
    }

    public function destroy(ContactType $contactType): RedirectResponse
    {
        return $this->destroyLookupItem($contactType, ContactType::class, 'Tipo de contato removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, ContactType::class, 'Tipos de contato removidos.');
    }
}
