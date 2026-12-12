<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\StatusDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StatusDefinitionApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex(
            $request,
            StatusDefinition::class,
            'commercial.documents.view',
            ['label', 'key'],
            function ($query, Request $request) {
                if (filled($request->string('entity_type')->toString())) {
                    $query->where('entity_type', $request->string('entity_type')->toString());
                }
            },
        );
    }

    public function show(Request $request, StatusDefinition $statusDefinition): GenericModelResource
    {
        return $this->simpleShow($request, $statusDefinition, 'commercial.documents.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:100'],
            'key' => ['required', 'string', 'max:100'],
            'label' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
        ]);

        return $this->simpleStore($request, StatusDefinition::class, $data, 'commercial.documents.update');
    }

    public function update(Request $request, StatusDefinition $statusDefinition): GenericModelResource
    {
        $data = $request->validate([
            'label' => ['sometimes', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
        ]);

        return $this->simpleUpdate($request, $statusDefinition, $data, 'commercial.documents.update');
    }

    public function destroy(Request $request, StatusDefinition $statusDefinition): JsonResponse
    {
        return $this->simpleDestroy($request, $statusDefinition, 'commercial.documents.update');
    }
}
