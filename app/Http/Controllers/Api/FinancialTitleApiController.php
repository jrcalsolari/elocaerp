<?php

namespace App\Http\Controllers\Api;

use App\Enums\FinancialTitleType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\FinancialTitleResource;
use App\Models\FinancialTitle;
use App\Services\Financial\FinancialTitleService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Authorization\FinancialTitlePermissions;
use App\Support\Http\HandlesModelCancellation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FinancialTitleApiController extends Controller
{
    use HandlesModelCancellation;
    use ResolvesApiPagination;

    public function __construct(
        private readonly FinancialTitleService $titles,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', FinancialTitle::class);

        $validated = $request->validate([
            'type' => ['sometimes', 'nullable', Rule::enum(FinancialTitleType::class)],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'due_date_from' => ['sometimes', 'nullable', 'date'],
            'due_date_to' => ['sometimes', 'nullable', 'date'],
            'due_date_start' => ['sometimes', 'nullable', 'date'],
            'due_date_end' => ['sometimes', 'nullable', 'date'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'partner_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $perPage = $this->apiPerPage($request);
        $query = FinancialTitle::query()
            ->with(['partner:id,name', 'chartOfAccount:id,name']);

        if (filled($validated['type'] ?? null)) {
            $query->where('type', $validated['type']);
        }

        $allowedTypes = FinancialTitlePermissions::allowedTypes($request->user());

        if (count($allowedTypes) < count(FinancialTitleType::cases())) {
            $query->whereIn('type', array_map(fn (FinancialTitleType $type) => $type->value, $allowedTypes));
        }

        if (filled($validated['status'] ?? null)) {
            $query->where('status', $validated['status']);
        }

        $dueFrom = $validated['due_date_from'] ?? $validated['due_date_start'] ?? null;
        $dueTo = $validated['due_date_to'] ?? $validated['due_date_end'] ?? null;

        if (filled($dueFrom)) {
            $query->whereDate('due_date', '>=', $dueFrom);
        }

        if (filled($dueTo)) {
            $query->whereDate('due_date', '<=', $dueTo);
        }

        if (filled($validated['partner_id'] ?? null)) {
            $query->where('partner_id', $validated['partner_id']);
        }

        $this->applySearchFilter(
            $query,
            $validated['q'] ?? null,
            ['description'],
        );

        $this->applyApiListSort(
            $request,
            $query,
            ['description', 'amount', 'due_date', 'status', 'created_at'],
            'due_date',
            'asc',
        );

        return FinancialTitleResource::collection($query->paginate($perPage));
    }

    public function show(FinancialTitle $financialTitle): FinancialTitleResource
    {
        $this->authorize('view', $financialTitle);

        return new FinancialTitleResource($financialTitle->load(['partner', 'chartOfAccount', 'paymentMethod']));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', FinancialTitle::class);

        $validated = $request->validate([
            'type' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
        ]);

        $type = FinancialTitleType::tryFrom((string) $validated['type']);
        abort_if($type !== null && ! FinancialTitlePermissions::allows($request->user(), 'create', $type), 403);

        $title = $this->titles->create($validated);

        return (new FinancialTitleResource($title))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, FinancialTitle $financialTitle): FinancialTitleResource
    {
        $this->authorize('update', $financialTitle);

        $title = $this->titles->update($financialTitle, $request->validate([
            'description' => ['sometimes', 'string'],
            'due_date' => ['nullable', 'date'],
        ]));

        return new FinancialTitleResource($title);
    }

    public function destroy(FinancialTitle $financialTitle): JsonResponse
    {
        $this->authorize('delete', $financialTitle);

        return $this->cancelModelJson($financialTitle);
    }
}
