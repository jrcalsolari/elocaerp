<?php

namespace App\Http\Controllers;

use App\Services\Relation\RelationModalResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class RelationModalController extends Controller
{
    public function show(Request $request, string $entity, RelationModalResolver $resolver): JsonResponse
    {
        try {
            $props = $resolver->resolve($entity, $request);
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }

        $config = config("relation_entities.{$entity}", []);

        return response()->json([
            'entity' => $entity,
            'modal' => $request->input('_modal', 'create'),
            'modalSize' => $config['modal_size'] ?? 'md',
            'label' => $config['label'] ?? $entity,
            'kind' => $config['kind'] ?? 'lookup',
            'props' => $props,
        ]);
    }
}
