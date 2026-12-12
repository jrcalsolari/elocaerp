<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BranchApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex(
            $request,
            Branch::class,
            'branches.manage',
            ['name', 'trade_name', 'document', 'email'],
            function ($query, Request $request) {
                if ($request->has('active')) {
                    $query->where('active', $request->boolean('active'));
                }
            },
        );
    }

    public function show(Request $request, Branch $branch): GenericModelResource
    {
        return $this->simpleShow($request, $branch, 'branches.manage');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, Branch::class, $data, 'branches.manage');
    }

    public function update(Request $request, Branch $branch): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $branch, $data, 'branches.manage');
    }

    public function destroy(Request $request, Branch $branch): JsonResponse
    {
        return $this->simpleDestroy($request, $branch, 'branches.manage');
    }
}
