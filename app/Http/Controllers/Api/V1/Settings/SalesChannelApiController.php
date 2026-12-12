<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\SalesChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesChannelApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, SalesChannel::class, 'commercial.documents.view', ['name']);
    }

    public function show(Request $request, SalesChannel $salesChannel): GenericModelResource
    {
        return $this->simpleShow($request, $salesChannel, 'commercial.documents.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, SalesChannel::class, $data, 'commercial.documents.create');
    }

    public function update(Request $request, SalesChannel $salesChannel): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $salesChannel, $data, 'commercial.documents.update');
    }

    public function destroy(Request $request, SalesChannel $salesChannel): JsonResponse
    {
        return $this->simpleDestroy($request, $salesChannel, 'commercial.documents.update');
    }
}
