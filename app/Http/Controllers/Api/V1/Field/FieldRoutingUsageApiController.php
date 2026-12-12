<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Services\Field\FieldRoutingQuotaService;
use App\Support\Field\FieldLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldRoutingUsageApiController extends Controller
{
    public function __invoke(Request $request, FieldRoutingQuotaService $quota): JsonResponse
    {
        $this->authorize('field.visits.view');

        return response()->json([
            ...$quota->usage(),
            'advanced_max_technicians' => FieldLimits::ADVANCED_ROUTING_MAX_TECHNICIANS,
            'advanced_max_visits' => FieldLimits::ADVANCED_ROUTING_MAX_VISITS,
        ]);
    }
}
