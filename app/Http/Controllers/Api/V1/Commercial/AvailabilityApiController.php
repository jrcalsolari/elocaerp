<?php

namespace App\Http\Controllers\Api\V1\Commercial;

use App\Http\Controllers\Controller;
use App\Services\Commercial\AvailabilityMatrixService;
use App\Services\Commercial\AvailabilityService;
use App\Services\CustomField\CustomFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvailabilityApiController extends Controller
{
    public function check(Request $request, AvailabilityService $service): JsonResponse
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        $validated = $request->validate([
            'product_id' => ['required', 'uuid'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'quantity' => ['sometimes', 'numeric', 'min:0.0001'],
            'warehouse_id' => ['nullable', 'uuid'],
        ]);

        return response()->json(
            $service->check(
                $validated['product_id'],
                $validated['start_date'],
                $validated['end_date'],
                $validated['warehouse_id'] ?? null,
            ),
        );
    }

    public function calendar(Request $request, AvailabilityMatrixService $matrix, CustomFieldService $customFields): JsonResponse
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($request->input('start_date') ?: now()->toDateString())],
            'warehouse_id' => ['nullable', 'uuid'],
        ]);

        $start = (string) $request->input('start_date', now()->toDateString());
        $end = (string) $request->input('end_date', now()->addDays(13)->toDateString());

        return response()->json(
            $matrix->matrix(
                $request,
                $start,
                $end,
                $customFields,
                $request->filled('warehouse_id') ? (string) $request->input('warehouse_id') : null,
                $request->input('search'),
            ),
        );
    }
}
