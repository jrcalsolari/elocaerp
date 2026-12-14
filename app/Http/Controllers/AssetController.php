<?php

namespace App\Http\Controllers;

use App\Http\Requests\Asset\ReverseAssetSaleRequest;
use App\Http\Requests\Asset\StoreAssetRequest;
use App\Http\Requests\Asset\TransferAssetRequest;
use App\Http\Requests\Asset\UpdateAssetRequest;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Asset\AssetService;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\ProductStockRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AssetController extends Controller
{
    use FlashesRelationSaved;
    use HandlesModelDeletion;

    public function index(Request $request, Product $product): RedirectResponse
    {
        abort_unless(ProductStockRules::hasRentalFleet($product), 404);

        return redirect()
            ->route('products.edit', $product)
            ->with('product_initial_tab', 'bens');
    }

    public function store(StoreAssetRequest $request, Product $product, AssetService $service): RedirectResponse
    {
        abort_unless(ProductStockRules::hasRentalFleet($product), 404);

        $record = $service->create(array_merge(
            $request->validated(),
            ['product_id' => $product->id, 'status' => $request->input('status', 'available')],
        ));

        return $this->backWithRelationSaved($request, 'asset', $record, 'Bem seriado cadastrado.');
    }

    public function update(UpdateAssetRequest $request, Product $product, Asset $asset, AssetService $service): RedirectResponse
    {
        abort_unless($asset->product_id === $product->id, 404);

        $service->update($asset, $request->validated());

        return $this->backWithRelationSaved($request, 'asset', $asset->fresh(), 'Bem seriado atualizado.');
    }

    public function destroy(Product $product, Asset $asset): RedirectResponse
    {
        abort_unless($asset->product_id === $product->id, 404);

        return $this->deleteModel($asset, 'Bem seriado removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request, Product $product): RedirectResponse
    {
        $models = Asset::query()
            ->where('product_id', $product->id)
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection($models, 'Bens seriados removidos.');
    }

    /**
     * QA2-X-019: a URL direta do bem abre a listagem de Equipamentos com o bem no overlay (padrão `.show`). O
     * overlay dentro do Editar do produto não tem rota de workspace (products.edit tem parâmetro) e dava 422.
     */
    public function show(Product $product, Asset $asset): RedirectResponse
    {
        abort_unless(ProductStockRules::hasRentalFleet($product), 404);
        abort_unless($asset->product_id === $product->id, 404);

        return redirect()
            ->route('products.equipments.index')
            ->with('workspace_modal', [
                'type' => 'show',
                'recordId' => $asset->id,
                'data' => [],
            ]);
    }

    public function transfer(
        TransferAssetRequest $request,
        Product $product,
        Asset $asset,
        AssetService $service,
    ): RedirectResponse {
        abort_unless($asset->product_id === $product->id, 404);

        try {
            $service->transfer(
                $asset,
                Warehouse::query()->findOrFail($request->input('to_warehouse_id')),
                $request->filled('to_branch_id')
                    ? Branch::query()->find($request->input('to_branch_id'))
                    : null,
                $request->input('notes'),
                $request->user()?->id,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['to_warehouse_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Bem transferido com sucesso.');
    }

    public function transition(Request $request, Product $product, Asset $asset, AssetService $service): RedirectResponse
    {
        abort_unless($asset->product_id === $product->id, 404);

        $validated = $request->validate([
            'status' => ['required', 'string', 'max:50'],
        ]);

        try {
            $service->transition($asset, $validated['status']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('success', 'Situação do bem atualizada.');
    }

    /**
     * QA2-COM-053: Vendido → Disponível com motivo e entrada de estorno (bem vendido por engano).
     */
    public function reverseSale(ReverseAssetSaleRequest $request, Product $product, Asset $asset, AssetService $service): RedirectResponse
    {
        abort_unless($asset->product_id === $product->id, 404);

        try {
            $service->reverseMistakenSale($asset, $request->validated('reason'), $request->user()?->id);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', 'Venda desfeita: o bem voltou à frota.');
    }

    public function storeMeter(Request $request, Product $product, Asset $asset, AssetService $service): RedirectResponse
    {
        abort_unless($asset->product_id === $product->id, 404);

        $validated = $request->validate([
            'meter_type' => ['required', 'string', 'max:50'],
            'value' => ['required', 'numeric', 'min:0'],
            'read_at' => ['nullable', 'date'],
        ]);

        $service->recordMeter($asset, $validated);

        return back()->with('success', 'Leitura de medidor registrada.');
    }
}
