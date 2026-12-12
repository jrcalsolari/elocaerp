<?php

namespace App\Http\Controllers\Settings;

use App\Enums\CommercialDocumentType;
use App\Http\Controllers\Controller;
use App\Models\DocumentSequence;
use App\Support\Organization\LocationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentSequenceController extends Controller
{
    public function sync(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sequences' => ['required', 'array'],
            'sequences.*.id' => ['nullable', 'uuid', 'exists:document_sequences,id'],
            'sequences.*.branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'sequences.*.document_type' => ['required', 'string', Rule::enum(CommercialDocumentType::class)],
            'sequences.*.prefix' => ['nullable', 'string', 'max:20'],
            'sequences.*.next_number' => ['required', 'integer', 'min:1'],
        ]);

        $access = LocationAccess::resolveForAuthenticatedUser();
        $keptIds = [];

        foreach ($validated['sequences'] as $row) {
            $access->assertCanAccessBranch($row['branch_id'] ?? null);

            $payload = [
                'branch_id' => $row['branch_id'] ?? null,
                'document_type' => $row['document_type'],
                'prefix' => $row['prefix'] ?? '',
                'next_number' => $row['next_number'],
            ];

            if (! empty($row['id'])) {
                $sequence = DocumentSequence::query()->findOrFail($row['id']);
                $access->assertCanAccessBranch($sequence->branch_id);
                $sequence->update($payload);
                $keptIds[] = $sequence->id;
            } else {
                $sequence = DocumentSequence::query()->updateOrCreate(
                    [
                        'branch_id' => $payload['branch_id'],
                        'document_type' => $payload['document_type'],
                    ],
                    $payload,
                );
                $keptIds[] = $sequence->id;
            }
        }

        // Só remove sequências fora da lista enviada DENTRO do escopo do ator — um admin
        // restrito a uma filial nunca apaga numerações de outra filial que nem viu no form.
        $deleteQuery = DocumentSequence::query()->whereNotIn('id', $keptIds);
        $access->constrainBranchColumn($deleteQuery);
        $deleteQuery->delete();

        return back()->with('success', 'Numerações atualizadas.');
    }
}
