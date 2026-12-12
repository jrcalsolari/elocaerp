<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Services\Field\FieldSyncPullService;
use App\Services\Field\FieldSyncPushService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldSyncApiController extends Controller
{
    public function pull(Request $request, FieldSyncPullService $pull): JsonResponse
    {
        $this->authorize('field.visits.view');

        $request->validate([
            'since' => ['sometimes', 'date'],
            'mine' => ['sometimes', 'boolean'],
            'sections' => ['sometimes', 'string', 'max:200'],
        ]);

        return response()->json($pull->pull($request));
    }

    public function push(
        Request $request,
        FieldSyncPushService $push,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'operations' => ['required', 'array'],
            'operations.*.kind' => ['nullable', Rule::in(FieldSyncPushService::KINDS)],
            'operations.*.op_id' => ['nullable', 'string', 'max:64'],
            'operations.*.id' => ['nullable', 'uuid'],
            'operations.*.status' => ['nullable', 'string'],
            'operations.*.context' => ['nullable', 'array'],
            'operations.*.payload' => ['nullable', 'array'],
        ]);

        $results = $push->push($request, $data['operations']);

        return response()->json(['results' => $results]);
    }
}
