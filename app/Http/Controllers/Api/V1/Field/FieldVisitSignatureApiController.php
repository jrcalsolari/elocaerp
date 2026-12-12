<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldVisit;
use App\Models\FieldVisitSignature;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldVisitSignatureApiController extends Controller
{
    public function index(FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');
        $this->assertOwnsVisit($technicians, $fieldVisit);

        $rows = FieldVisitSignature::query()
            ->where('field_visit_id', $fieldVisit->id)
            ->orderBy('signed_at')
            ->get(['id', 'role', 'signer_name', 'signed_at']);

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.update');
        $this->assertOwnsVisit($technicians, $fieldVisit);

        $data = $request->validate([
            'role' => ['required', Rule::in(['customer', 'technician', 'witness', 'other'])],
            'signer_name' => ['nullable', 'string', 'max:255'],
            'signature' => ['required', 'string', 'max:500000'],
        ]);

        $row = FieldVisitSignature::query()->create([
            'field_visit_id' => $fieldVisit->id,
            'role' => $data['role'],
            'signer_name' => $data['signer_name'] ?? null,
            'signature' => $data['signature'],
            'signed_at' => now(),
        ]);

        if ($data['role'] === 'customer' && $fieldVisit->customer_signature === null) {
            $fieldVisit->update([
                'customer_signature' => $data['signature'],
                'signed_at' => now(),
            ]);
        }

        return response()->json(['data' => $row], 201);
    }

    private function assertOwnsVisit(FieldTechnicianResolver $technicians, FieldVisit $visit): void
    {
        $technician = $technicians->forUser(request()->user());
        if ($technician === null || $visit->responsible_technician_id !== $technician->id) {
            abort(403);
        }
    }
}
