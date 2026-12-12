<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\SlaPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SlaPolicyApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, SlaPolicy::class, 'tickets.sla_policies.manage', ['name']);
    }

    public function show(Request $request, SlaPolicy $slaPolicy): GenericModelResource
    {
        return $this->simpleShow($request, $slaPolicy, 'tickets.sla_policies.manage');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, SlaPolicy::class, $data, 'tickets.sla_policies.manage');
    }

    public function update(Request $request, SlaPolicy $slaPolicy): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $slaPolicy, $data, 'tickets.sla_policies.manage');
    }

    public function destroy(Request $request, SlaPolicy $slaPolicy): JsonResponse
    {
        return $this->simpleDestroy($request, $slaPolicy, 'tickets.sla_policies.manage');
    }
}
