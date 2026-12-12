<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\CustomFieldDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomFieldDefinitionApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex(
            $request,
            CustomFieldDefinition::class,
            'products.view',
            ['label', 'key'],
            function ($query, Request $request) {
                if (filled($request->string('entity_type')->toString())) {
                    $query->where('entity_type', $request->string('entity_type')->toString());
                }
            },
        );
    }

    public function show(Request $request, CustomFieldDefinition $customFieldDefinition): GenericModelResource
    {
        return $this->simpleShow($request, $customFieldDefinition, 'products.view');
    }
}
