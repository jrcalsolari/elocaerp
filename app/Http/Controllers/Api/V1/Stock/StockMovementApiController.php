<?php

namespace App\Http\Controllers\Api\V1\Stock;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StockMovementResource;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMovementApiController extends Controller
{
    use ResolvesApiPagination;

    public function __construct(
        private readonly StockService $stock,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('stock.view'), 403);

        $query = StockMovement::query()->with(['product', 'warehouse.branch'])->latest();

        if (filled($request->string('product_id')->toString())) {
            $query->where('product_id', $request->string('product_id')->toString());
        }

        if (filled($request->string('warehouse_id')->toString())) {
            $query->where('warehouse_id', $request->string('warehouse_id')->toString());
        }

        if (filled($request->string('type')->toString())) {
            $query->where('type', $request->string('type')->toString());
        }

        return StockMovementResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function adjust(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('stock.adjust'), 403);

        $validated = $request->validate([
            'product_id' => ['required', 'uuid'],
            'warehouse_id' => ['required', 'uuid'],
            'quantity' => ['required', 'numeric'],
            'direction' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $this->stock->adjust(
            Product::query()->findOrFail($validated['product_id']),
            Warehouse::query()->findOrFail($validated['warehouse_id']),
            (float) $validated['quantity'],
            $validated['notes'] ?? null,
            $request->user()?->id,
            $validated['direction'] ?? null,
        );

        return response()->json(['message' => 'Ajuste registrado.'], 201);
    }

    public function transfer(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('stock.transfer'), 403);

        $validated = $request->validate([
            'product_id' => ['required', 'uuid'],
            'from_warehouse_id' => ['required', 'uuid'],
            'to_warehouse_id' => ['required', 'uuid'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'notes' => ['nullable', 'string'],
        ]);

        $this->stock->transfer(
            Product::query()->findOrFail($validated['product_id']),
            Warehouse::query()->findOrFail($validated['from_warehouse_id']),
            Warehouse::query()->findOrFail($validated['to_warehouse_id']),
            (float) $validated['quantity'],
            $validated['notes'] ?? null,
            $request->user()?->id,
        );

        return response()->json(['message' => 'Transferência registrada.'], 201);
    }
}
