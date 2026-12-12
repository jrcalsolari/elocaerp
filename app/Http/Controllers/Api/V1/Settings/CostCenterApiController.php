<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\CostCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CostCenterApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, CostCenter::class, 'financial.titles.view', ['name', 'code']);
    }

    public function show(Request $request, CostCenter $costCenter): GenericModelResource
    {
        return $this->simpleShow($request, $costCenter, 'financial.titles.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, CostCenter::class, $data, 'financial.titles.create');
    }

    public function update(Request $request, CostCenter $costCenter): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $costCenter, $data, 'financial.titles.update');
    }

    public function destroy(Request $request, CostCenter $costCenter): JsonResponse
    {
        return $this->simpleDestroy($request, $costCenter, 'financial.titles.update');
    }
}
