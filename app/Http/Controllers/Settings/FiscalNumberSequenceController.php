<?php

namespace App\Http\Controllers\Settings;

use App\Enums\FiscalDocumentType;
use App\Http\Controllers\Controller;
use App\Services\Fiscal\FiscalNumberSequenceSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FiscalNumberSequenceController extends Controller
{
    public function sync(Request $request, FiscalNumberSequenceSyncService $service): RedirectResponse
    {
        $this->authorize('settings.document_sequences.update');

        $validated = $request->validate([
            'sequences' => ['present', 'array'],
            'sequences.*.id' => ['nullable', 'uuid', 'exists:fiscal_number_sequences,id'],
            'sequences.*.branch_id' => ['required', 'uuid', 'exists:branches,id'],
            'sequences.*.type' => ['required', 'string', Rule::in([
                FiscalDocumentType::Nfe->value,
                FiscalDocumentType::Nfce->value,
                FiscalDocumentType::Nfse->value,
            ])],
            'sequences.*.series' => ['required', 'string', 'max:5'],
            'sequences.*.next_number' => ['required', 'integer', 'min:1'],
        ]);

        $service->sync($validated['sequences']);

        return back()->with('success', 'Numeração fiscal atualizada.');
    }
}
