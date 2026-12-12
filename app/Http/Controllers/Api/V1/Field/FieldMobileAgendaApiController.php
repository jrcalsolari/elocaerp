<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Services\Field\FieldTechnicianResolver;
use App\Services\Field\FieldVisitAgendaOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class FieldMobileAgendaApiController extends Controller
{
    public function reorder(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldVisitAgendaOrderService $agenda,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'visit_ids' => ['required', 'array', 'min:1'],
            'visit_ids.*' => ['uuid', 'exists:field_visits,id'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            throw ValidationException::withMessages([
                'visit_ids' => ['Colaborador de campo não vinculado ao usuário.'],
            ]);
        }

        try {
            $count = $agenda->reorderForTechnician(
                $technician->id,
                $data['date'],
                $data['visit_ids'],
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['visit_ids' => [$exception->getMessage()]]);
        }

        return response()->json(['ok' => true, 'reordered' => $count]);
    }
}
