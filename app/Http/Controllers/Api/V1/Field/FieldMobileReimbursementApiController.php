<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldExpense;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileReimbursementApiController extends Controller
{
    public function index(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.expenses.view');

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['data' => []]);
        }

        $rows = FieldExpense::query()
            ->where('field_technician_id', $technician->id)
            ->where('expense_kind', 'reimbursement')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get(['id', 'amount', 'description', 'status', 'field_visit_id', 'created_at']);

        return response()->json(['data' => $rows]);
    }
}
