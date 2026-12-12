<?php

namespace App\Http\Controllers\Financial;

use App\Http\Controllers\Controller;
use App\Services\Financial\FinancialTitleGroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FinancialTitleBulkController extends Controller
{
    public function group(Request $request, FinancialTitleGroupService $service): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:2'],
            'ids.*' => ['uuid', 'exists:financial_titles,id'],
        ]);

        $service->group($validated['ids']);

        return back()->with('success', 'Títulos agrupados com sucesso.');
    }
}
