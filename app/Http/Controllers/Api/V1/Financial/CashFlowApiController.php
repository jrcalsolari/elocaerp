<?php

namespace App\Http\Controllers\Api\V1\Financial;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\CashFlowEntry;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CashFlowApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('financial.titles.view'), 403);

        $validated = $request->validate([
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'financial_account_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $query = CashFlowEntry::query()->latest('entry_date');

        if (filled($validated['from'] ?? null)) {
            $query->whereDate('entry_date', '>=', $validated['from']);
        }

        if (filled($validated['to'] ?? null)) {
            $query->whereDate('entry_date', '<=', $validated['to']);
        }

        if (filled($validated['financial_account_id'] ?? null)) {
            $query->where('financial_account_id', $validated['financial_account_id']);
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }
}
