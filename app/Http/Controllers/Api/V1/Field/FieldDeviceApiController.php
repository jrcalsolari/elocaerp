<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Models\FieldTechnicianDevice;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldDeviceApiController extends Controller
{
    public function register(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $data = $request->validate([
            'field_technician_id' => ['required', 'uuid', 'exists:field_technicians,id'],
            'device_uid' => ['required', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'max:40'],
            'push_token' => ['nullable', 'string', 'max:255'],
        ]);

        $technician = FieldTechnician::query()->findOrFail($data['field_technician_id']);
        $ownTechnician = $technicians->forUser($request->user());

        if ($ownTechnician !== null && $ownTechnician->id === $technician->id) {
            $this->authorize('field.visits.view');
        } else {
            $this->authorize('field.technicians.update');
        }

        FieldTechnicianDevice::query()->updateOrCreate(
            [
                'field_technician_id' => $technician->id,
                'device_uid' => $data['device_uid'],
            ],
            [
                'platform' => $data['platform'] ?? null,
                'last_seen_at' => now(),
            ],
        );

        if (! empty($data['push_token'])) {
            $technician->update(['device_push_token' => $data['push_token']]);
        }

        return response()->json(['ok' => true]);
    }
}
