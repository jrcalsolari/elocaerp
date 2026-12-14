<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreProductUnitRequest;
use App\Http\Requests\Settings\UpdateProductUnitRequest;
use App\Models\ProductUnit;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductUnitController extends Controller
{
    use DestroysLookupItem;
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use RendersLookupIndex;

    private const FIELDS = [
        ['key' => 'code', 'label' => 'Código', 'required' => true],
        ['key' => 'name', 'label' => 'Nome', 'required' => true],
        ['key' => 'fractional_quantity', 'label' => 'Aceita quantidade fracionada', 'type' => 'boolean'],
    ];

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderLookupIndex(
            $request,
            $tql,
            ProductUnit::class,
            'Unidades',
            'unidade',
            self::FIELDS,
            [
                'store' => 'settings.product-units.store',
                'update' => 'settings.product-units.update',
                'destroy' => 'settings.product-units.destroy',
                'bulkDestroy' => 'settings.product-units.bulk-destroy',
            ],
            ['code', 'name', 'fractional_quantity', 'active', 'created_at'],
            'product-units',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'product-units');
    }

    public function store(StoreProductUnitRequest $request): RedirectResponse
    {
        $record = ProductUnit::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'productUnit', $record, 'Unidade criada.');
    }

    public function update(UpdateProductUnitRequest $request, ProductUnit $productUnit): RedirectResponse
    {
        $productUnit->update($request->validated());

        return $this->backWithRelationSaved($request, 'productUnit', $productUnit->fresh(), 'Unidade atualizada.');
    }

    public function destroy(ProductUnit $productUnit): RedirectResponse
    {
        return $this->destroyLookupItem($productUnit, ProductUnit::class, 'Unidade removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, ProductUnit::class, 'Unidades removidas.');
    }
}
