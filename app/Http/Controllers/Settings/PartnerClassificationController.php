<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Controllers\Settings\Concerns\ValidatesUniqueLookupName;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\PartnerClassification;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerClassificationController extends Controller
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
            PartnerClassification::class,
            'Classificações de parceiro',
            'classificação',
            self::FIELDS,
            [
                'store' => 'settings.partner-classifications.store',
                'update' => 'settings.partner-classifications.update',
                'destroy' => 'settings.partner-classifications.destroy',
                'bulkDestroy' => 'settings.partner-classifications.bulk-destroy',
            ],
            ['name', 'active', 'created_at'],
            'partner-classifications',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'partner-classifications');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('partner_classifications'),
            'active' => ['boolean'],
        ]);
        $record = PartnerClassification::query()->create($validated);

        return $this->backWithRelationSaved($request, 'partnerClassification', $record, 'Classificação criada.');
    }

    public function update(Request $request, PartnerClassification $partnerClassification): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('partner_classifications', $partnerClassification->id, false),
            'active' => ['boolean'],
        ]);
        $partnerClassification->update($validated);

        return $this->backWithRelationSaved($request, 'partnerClassification', $partnerClassification->fresh(), 'Classificação atualizada.');
    }

    public function destroy(PartnerClassification $partnerClassification): RedirectResponse
    {
        return $this->destroyLookupItem($partnerClassification, PartnerClassification::class, 'Classificação removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, PartnerClassification::class, 'Classificações removidas.');
    }
}
