<?php

namespace App\Http\Controllers\Api\V1\Stock;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StockBalanceResource;
use App\Services\Stock\StockService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockBalanceApiController extends Controller
{
    use ResolvesApiPagination;

    public function __construct(
        private readonly StockService $stock,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('stock.view'), 403);

        $query = $this->stock->balancesQuery();
        $this->stock->applyProductSearch($query, $request->input('q') ?? $request->input('search'));

        if (filled($request->string('warehouse_id')->toString())) {
            $query->where('warehouse_id', $request->string('warehouse_id')->toString());
        }

        if (filled($request->string('product_id')->toString())) {
            $query->where('product_id', $request->string('product_id')->toString());
        }

        return StockBalanceResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }
}
