<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreWarehouseApiRequest;
use App\Http\Requests\Api\V1\UpdateWarehouseApiRequest;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex(
            $request,
            Warehouse::class,
            'stock.view',
            ['name', 'code'],
            function ($query, Request $request) {
                if ($request->has('active')) {
                    $query->where('active', $request->boolean('active'));
                }

                if (filled($request->string('branch_id')->toString())) {
                    $query->where('branch_id', $request->string('branch_id')->toString());
                }
            },
            ['branch:id,name', 'fieldTechnician.partner:id,name'],
        );
    }

    public function show(Request $request, Warehouse $warehouse): GenericModelResource
    {
        return $this->simpleShow(
            $request,
            $warehouse->load(['branch', 'fieldTechnician.partner']),
            'stock.view',
        );
    }

    public function store(StoreWarehouseApiRequest $request): JsonResponse
    {
        return $this->simpleStore($request, Warehouse::class, $request->validated(), 'stock.view');
    }

    public function update(UpdateWarehouseApiRequest $request, Warehouse $warehouse): GenericModelResource
    {
        return $this->simpleUpdate($request, $warehouse, $request->validated(), 'stock.view');
    }

    public function destroy(Request $request, Warehouse $warehouse): JsonResponse
    {
        return $this->simpleDestroy($request, $warehouse, 'stock.view');
    }
}
