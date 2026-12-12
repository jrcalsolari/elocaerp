<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\FiscalDocument;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FiscalDocumentApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('fiscal.documents.view'), 403);

        $validated = $request->validate([
            'type' => ['sometimes', 'nullable', Rule::enum(FiscalDocumentType::class)],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $query = FiscalDocument::query()->with(['partner:id,name'])->latest();

        if (filled($validated['type'] ?? null)) {
            $query->where('type', $validated['type']);
        }

        if (filled($validated['status'] ?? null)) {
            $query->where('status', $validated['status']);
        }

        $this->applySearchFilter($query, $validated['q'] ?? null, ['number', 'access_key']);

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, FiscalDocument $fiscalDocument): GenericModelResource
    {
        abort_unless($request->user()?->can('fiscal.documents.view'), 403);

        return new GenericModelResource($fiscalDocument->load(['partner', 'items']));
    }
}
