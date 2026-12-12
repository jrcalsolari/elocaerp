<?php

namespace App\Http\Controllers\Operation;

use App\Http\Controllers\Controller;
use App\Services\Operation\PurchaseFromXmlImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PurchaseXmlImportController extends Controller
{
    public function store(Request $request, PurchaseFromXmlImportService $service): RedirectResponse
    {
        $validated = $request->validate([
            'xml' => ['required_without:xml_file', 'string', 'max:5242880'],
            'xml_file' => ['required_without:xml', 'file', 'extensions:xml', 'max:5120'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'warehouse_id' => ['nullable', 'uuid', 'exists:warehouses,id'],
        ]);

        $xml = $validated['xml'] ?? $request->file('xml_file')->getContent();

        try {
            $purchase = $service->import($xml, [
                'branch_id' => $validated['branch_id'] ?? null,
                'warehouse_id' => $validated['warehouse_id'] ?? null,
            ]);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['xml' => $exception->getMessage()]);
        }

        return redirect()
            ->route('operation.purchases.index')
            ->with('workspace_modal', [
                'type' => 'show-purchase',
                'recordId' => $purchase->id,
                'data' => [],
            ])
            ->with('success', "Compra {$purchase->number} importada da NF-e.");
    }
}
