<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldPending;
use App\Models\FieldVisit;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobilePendingTasksApiController extends Controller
{
    public function index(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['data' => ['visits' => [], 'pendings' => []]]);
        }

        $visits = FieldVisit::query()
            ->with([
                'serviceOrder:id,number',
                'activityType:id,name,color',
                'address:id,street,city,partner_id,latitude,longitude',
                'address.partner:id,name',
            ])
            ->where('responsible_technician_id', $technician->id)
            ->whereNull('archived_at')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderBy('scheduled_at')
            ->limit(100)
            ->get()
            ->map(function (FieldVisit $visit) {
                $street = $visit->address?->street;
                $city = $visit->address?->city;

                return [
                    'id' => $visit->id,
                    'status' => $visit->status instanceof \BackedEnum ? $visit->status->value : (string) $visit->status,
                    'scheduled_at' => $visit->scheduled_at?->toIso8601String(),
                    'service_order_number' => $visit->serviceOrder?->number,
                    'activity_type' => $visit->activityType?->name,
                    'activity_color' => $visit->activityType?->color,
                    'client_name' => $visit->address?->partner?->name,
                    'address_label' => filled($street) || filled($city)
                        ? trim(collect([$street, $city])->filter()->implode(', '))
                        : null,
                    'latitude' => $visit->address?->latitude !== null ? (float) $visit->address->latitude : null,
                    'longitude' => $visit->address?->longitude !== null ? (float) $visit->address->longitude : null,
                ];
            });

        $pendings = FieldPending::query()
            ->with(['visit:id,sequence,commercial_document_id', 'visit.serviceOrder:id,number'])
            ->whereNull('resolved_at')
            ->whereHas('visit', fn ($q) => $q->where('responsible_technician_id', $technician->id))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (FieldPending $pending) => [
                'id' => $pending->id,
                'field_visit_id' => $pending->field_visit_id,
                'title' => $pending->title,
                'description' => $pending->description,
                'status' => $pending->status,
                'due_at' => $pending->due_at?->toIso8601String(),
                'service_order_number' => $pending->visit?->serviceOrder?->number,
                'visit_sequence' => $pending->visit?->sequence,
            ]);

        return response()->json([
            'data' => [
                'visits' => $visits,
                'pendings' => $pendings,
            ],
        ]);
    }
}
