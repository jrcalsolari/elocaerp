<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Controllers\Settings\Concerns\ValidatesUniqueLookupName;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\SalesChannel;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesChannelController extends Controller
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
            SalesChannel::class,
            'Canais de venda',
            'canal de venda',
            self::FIELDS,
            [
                'store' => 'settings.sales-channels.store',
                'update' => 'settings.sales-channels.update',
                'destroy' => 'settings.sales-channels.destroy',
                'bulkDestroy' => 'settings.sales-channels.bulk-destroy',
            ],
            ['name', 'active', 'created_at'],
            'sales-channels',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'sales-channels');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('sales_channels'),
            'active' => ['boolean'],
        ]);
        $record = SalesChannel::query()->create($validated);

        return $this->backWithRelationSaved($request, 'salesChannel', $record, 'Canal de venda criado.');
    }

    public function update(Request $request, SalesChannel $salesChannel): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('sales_channels', $salesChannel->id, false),
            'active' => ['boolean'],
        ]);
        $salesChannel->update($validated);

        return $this->backWithRelationSaved($request, 'salesChannel', $salesChannel->fresh(), 'Canal de venda atualizado.');
    }

    public function destroy(SalesChannel $salesChannel): RedirectResponse
    {
        return $this->destroyLookupItem($salesChannel, SalesChannel::class, 'Canal de venda removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, SalesChannel::class, 'Canais de venda removidos.');
    }
}
