<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Support\Field\FieldPauseReasonCatalog;
use Illuminate\Http\JsonResponse;

class FieldMobilePauseReasonApiController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('field.visits.view');

        return response()->json(['data' => FieldPauseReasonCatalog::all()]);
    }
}
