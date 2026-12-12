<?php

namespace App\Http\Controllers\Api\V1\Financial;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Services\Financial\SettlementService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FinancialSettlementApiController extends Controller
{
    use ResolvesApiPagination;

    public function __construct(
        private readonly SettlementService $settlements,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('financial.titles.view'), 403);

        $query = FinancialSettlement::query()->with([
            'title:id,description,type',
            'financialAccount:id,name',
            'paymentMethod:id,name',
        ])->latest();

        if (filled($request->string('title_id')->toString())) {
            $query->where('financial_title_id', $request->string('title_id')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, FinancialSettlement $financialSettlement): GenericModelResource
    {
        abort_unless($request->user()?->can('financial.titles.view'), 403);

        return new GenericModelResource($financialSettlement->load(['title', 'financialAccount', 'paymentMethod']));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('financial.titles.settle'), 403);

        $validated = $request->validate([
            'financial_title_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'settled_at' => ['nullable', 'date'],
            'financial_account_id' => ['nullable', 'uuid'],
            'payment_method_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string'],
        ]);

        $title = FinancialTitle::query()->findOrFail($validated['financial_title_id']);
        abort_unless(FinancialTitlePermissions::allows($request->user(), 'settle', $title->type), 403);
        $settlement = $this->settlements->settle($title, $validated);

        return (new GenericModelResource($settlement))
            ->response()
            ->setStatusCode(201);
    }

    public function reverse(Request $request, FinancialSettlement $financialSettlement): JsonResponse
    {
        abort_unless($request->user()?->can('financial.titles.settle'), 403);
        abort_unless(FinancialTitlePermissions::allows($request->user(), 'settle', $financialSettlement->title()->firstOrFail()->type), 403);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->settlements->reverse(
            $financialSettlement,
            $validated['reason'] ?? 'Estorno via API',
        );

        return response()->json(['message' => 'Baixa estornada.']);
    }
}
