<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductLabels\StoreProductLabelPrintConfigRequest;
use App\Http\Requests\ProductLabels\UpdateProductLabelPrintConfigRequest;
use App\Models\ProductLabelPrintConfig;
use Illuminate\Http\RedirectResponse;

class ProductLabelPrintConfigController extends Controller
{
    public function store(StoreProductLabelPrintConfigRequest $request): RedirectResponse
    {
        ProductLabelPrintConfig::query()->create($request->validated());

        return back()->with('success', 'Configuração de impressão salva.');
    }

    public function update(UpdateProductLabelPrintConfigRequest $request, ProductLabelPrintConfig $printConfig): RedirectResponse
    {
        $printConfig->update($request->validated());

        return back()->with('success', 'Configuração de impressão atualizada.');
    }

    public function destroy(ProductLabelPrintConfig $printConfig): RedirectResponse
    {
        $printConfig->delete();

        return back()->with('success', 'Configuração de impressão removida.');
    }
}
