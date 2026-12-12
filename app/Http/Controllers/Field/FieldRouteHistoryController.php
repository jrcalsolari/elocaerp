<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Services\Field\FieldRouteHistoryAnalyticsService;
use App\Support\Field\FieldLimits;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldRouteHistoryController extends Controller
{
    public function index(Request $request, FieldRouteHistoryAnalyticsService $analytics): Response
    {
        $this->authorize('field.visits.view');

        $since = now()->subDays(FieldLimits::GPS_ROUTE_RETENTION_DAYS);
        $technicianId = $request->input('technician_id');
        $ganttDate = $request->input('gantt_date', now()->toDateString());

        $query = FieldGpsPoint::query()
            ->where('recorded_at', '>=', $since)
            ->orderBy('recorded_at');

        if ($technicianId) {
            $query->where('field_technician_id', $technicianId);
        }

        $points = $query->limit(5000)->get([
            'id',
            'field_technician_id',
            'latitude',
            'longitude',
            'recorded_at',
            'accuracy_meters',
        ]);

        $gpsQuality = $analytics->gpsQuality($points);
        $ganttSegments = $technicianId
            ? $analytics->ganttSegmentsForTechnician((string) $technicianId, (string) $ganttDate)
            : [];
        $kmComparison = $technicianId
            ? $analytics->kmComparisonForDay((string) $technicianId, (string) $ganttDate)
            : null;

        return Inertia::render('Field/Routes/History', [
            'points' => $points,
            'technicians' => FieldTechnician::query()
                ->with('partner:id,name')
                ->whereNull('archived_at')
                ->orderBy('id')
                ->get(['id', 'partner_id']),
            'since' => $since->toDateString(),
            'selected_technician_id' => $technicianId,
            'gantt_date' => $ganttDate,
            'gantt_segments' => $ganttSegments,
            'gps_quality' => $gpsQuality,
            'km_comparison' => $kmComparison,
        ]);
    }
}
