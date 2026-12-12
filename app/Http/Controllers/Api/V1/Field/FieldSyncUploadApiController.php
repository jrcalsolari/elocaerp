<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FieldVisitAttachment;
use App\Services\Field\FieldPhotoWatermarkService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FieldSyncUploadApiController extends Controller
{
    public function store(Request $request, FieldTechnicianResolver $technicians, FieldPhotoWatermarkService $watermark): JsonResponse
    {
        $this->authorize('field.visits.update');

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            throw ValidationException::withMessages([
                'file' => ['Colaborador de campo não vinculado.'],
            ]);
        }

        $data = $request->validate([
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'op_id' => ['nullable', 'string', 'max:64'],
            'file' => ['required_without:image_data', 'file', 'max:51200'],
            'image_data' => ['required_without:file', 'string', 'max:800000'],
            'caption' => ['nullable', 'string', 'max:255'],
            'mime' => ['nullable', 'string', 'max:120'],
        ]);

        $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $imageData = $data['image_data'] ?? null;
        $mime = $data['mime'] ?? 'image/jpeg';

        if ($imageData === null && $request->hasFile('file')) {
            $file = $request->file('file');
            $mime = $file->getMimeType() ?? $mime;
            $imageData = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file->getRealPath()));
        }

        if ($imageData !== null && str_starts_with($mime, 'image/')) {
            $imageData = $watermark->applyToDataUrl($visit, $imageData, $request->user());
        }

        $attachment = FieldVisitAttachment::query()->create([
            'field_visit_id' => $visit->id,
            'caption' => $data['caption'] ?? null,
            'mime' => $mime,
            'image_data' => $imageData,
            'field_technician_id' => $technician->id,
        ]);

        return response()->json([
            'id' => $attachment->id,
            'op_id' => $data['op_id'] ?? null,
        ], 201);
    }

    private function assertTechnicianOwnsVisit(FieldTechnician $technician, FieldVisit $visit): void
    {
        if ($visit->responsible_technician_id !== $technician->id) {
            throw ValidationException::withMessages([
                'field_visit_id' => ['Visita não pertence ao colaborador logado.'],
            ]);
        }
    }
}
