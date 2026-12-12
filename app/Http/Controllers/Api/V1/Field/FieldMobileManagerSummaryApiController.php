<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FieldMobileManagerSummaryApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $date = $request->validate(['date' => ['nullable', 'date']])['date'] ?? now()->toDateString();

        $technicians = FieldTechnician::query()
            ->whereNull('archived_at')
            ->where('license_active', true)
            ->with('partner:id,name')
            ->orderBy('id')
            ->get(['id', 'partner_id']);

        $counts = FieldVisit::query()
            ->select('responsible_technician_id', 'status', DB::raw('count(*) as total'))
            ->whereDate('scheduled_at', $date)
            ->whereNull('archived_at')
            ->groupBy('responsible_technician_id', 'status')
            ->get()
            ->groupBy('responsible_technician_id');

        $rows = $technicians->map(function (FieldTechnician $tech) use ($counts) {
            $byStatus = [];
            foreach ($counts->get($tech->id, collect()) as $row) {
                $byStatus[(string) $row->status] = (int) $row->total;
            }

            return [
                'field_technician_id' => $tech->id,
                'name' => $tech->partner?->name,
                'visits_by_status' => $byStatus,
                'visits_total' => array_sum($byStatus),
            ];
        });

        return response()->json([
            'data' => [
                'date' => $date,
                'technicians' => $rows,
            ],
        ]);
    }
}
