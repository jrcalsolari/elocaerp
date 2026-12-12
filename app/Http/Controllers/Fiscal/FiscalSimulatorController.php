<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Fiscal\FiscalSimulatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FiscalSimulatorController extends Controller
{
    public function index(FiscalSimulatorService $simulator): Response
    {
        return Inertia::render('Fiscal/Simulator/Index', $simulator->formCatalog());
    }

    public function simulate(Request $request, FiscalSimulatorService $simulator): JsonResponse
    {
        $validated = $request->validate([
            'base_amount' => ['required', 'numeric', 'min:0'],
            'tax_group_id' => ['nullable', 'exists:tax_groups,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'operation_nature_id' => ['nullable', 'exists:operation_natures,id'],
            'destination_state' => ['nullable', 'string', 'size:2'],
            'product_id' => ['nullable', 'exists:products,id'],
            'is_shipment' => ['boolean'],
            'scenario' => ['nullable', 'string', 'max:40'],
            'lines' => ['nullable', 'array'],
            'lines.*.type' => ['nullable', 'string'],
            'lines.*.amount' => ['nullable', 'numeric'],
            'lines.*.lc116_code' => ['nullable', 'string'],
            'lines.*.pcr_applicable' => ['boolean'],
            'lines.*.iss_rate' => ['nullable', 'numeric'],
        ]);

        if (! empty($validated['product_id'])) {
            $product = Product::query()->findOrFail($validated['product_id']);
            $result = $simulator->simulateProduct($product, $validated);
        } else {
            $result = $simulator->simulate($validated);
        }

        return response()->json($result);
    }
}
