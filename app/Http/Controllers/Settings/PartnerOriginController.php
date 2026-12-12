<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Controllers\Settings\Concerns\ValidatesUniqueLookupName;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\PartnerOrigin;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerOriginController extends Controller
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
            PartnerOrigin::class,
            'Origens de parceiro',
            'origem',
            self::FIELDS,
            [
                'store' => 'settings.partner-origins.store',
                'update' => 'settings.partner-origins.update',
                'destroy' => 'settings.partner-origins.destroy',
                'bulkDestroy' => 'settings.partner-origins.bulk-destroy',
            ],
            ['name', 'active', 'created_at'],
            'partner-origins',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'partner-origins');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('partner_origins'),
            'active' => ['boolean'],
        ]);
        $record = PartnerOrigin::query()->create($validated);

        return $this->backWithRelationSaved($request, 'partnerOrigin', $record, 'Origem criada.');
    }

    public function update(Request $request, PartnerOrigin $partnerOrigin): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('partner_origins', $partnerOrigin->id, false),
            'active' => ['boolean'],
        ]);
        $partnerOrigin->update($validated);

        return $this->backWithRelationSaved($request, 'partnerOrigin', $partnerOrigin->fresh(), 'Origem atualizada.');
    }

    public function destroy(PartnerOrigin $partnerOrigin): RedirectResponse
    {
        return $this->destroyLookupItem($partnerOrigin, PartnerOrigin::class, 'Origem removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, PartnerOrigin::class, 'Origens removidas.');
    }
}
