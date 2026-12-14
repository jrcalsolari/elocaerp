<?php

namespace App\Http\Controllers\Field;

use App\Enums\EntityType;
use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Field\RescheduleFieldVisitRequest;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Services\Field\FieldGpsService;
use App\Services\Field\FieldRoutingOrchestrator;
use App\Services\Field\FieldSlaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class FieldDispatchController extends Controller
{
    use RequiresFieldModule;

    public function calendar(Request $request): Response
    {
        $this->authorize('field.dispatch.view');

        $calendarMonth = $this->normalizeCalendarMonth($request->input('calendar_month'));
        $request->merge(['calendar_month' => $calendarMonth]);

        $visits = $this->visitPayload($request);

        return Inertia::render('Field/Dispatch/Calendar', [
            'visits' => $visits,
            'calendar' => $this->buildCalendarGrid($calendarMonth, $visits),
            'technicians' => $this->technicianOptions(),
            'filters' => array_merge($this->dispatchFilters($request), [
                'calendar_month' => $calendarMonth,
            ]),
            'statusEntity' => EntityType::FieldVisit->value,
        ]);
    }

    public function timeline(Request $request): Response
    {
        $this->authorize('field.dispatch.view');

        $this->applyDefaultTimelineRange($request);

        return Inertia::render('Field/Dispatch/Timeline', [
            'visits' => $this->visitPayload($request),
            'technicians' => $this->technicianOptions(),
            'filters' => $this->dispatchFilters($request),
            'statusEntity' => EntityType::FieldVisit->value,
        ]);
    }

    public function map(Request $request, FieldGpsService $gps): Response
    {
        $this->authorize('field.dispatch.view');

        $this->applyDefaultTimelineRange($request);

        return Inertia::render('Field/Dispatch/Map', [
            'visits' => $this->visitPayload($request, withCoords: true),
            'technicians' => $this->technicianOptions(),
            'technicianLocations' => $gps->latestLocationsByTechnician(24),
            'filters' => $this->dispatchFilters($request),
            'statusEntity' => EntityType::FieldVisit->value,
        ]);
    }

    public function technicianLocations(Request $request, FieldGpsService $gps): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $hours = min(72, max(1, (int) $request->input('hours', 24)));

        return response()->json(['data' => $gps->latestLocationsByTechnician($hours)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dispatchFilters(Request $request): array
    {
        return [
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'technician_id' => $request->input('technician_id'),
        ];
    }

    /**
     * @return list<array{id: string, name: string|null}>
     */
    private function technicianOptions(): array
    {
        return FieldTechnician::query()
            ->whereNull('archived_at')
            ->with('partner:id,name')
            ->get()
            ->map(fn (FieldTechnician $t) => ['id' => $t->id, 'name' => $t->partner?->name])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function visitPayload(Request $request, bool $withCoords = false): array
    {
        $query = FieldVisit::query()
            ->with(['responsibleTechnician.partner:id,name', 'address', 'serviceOrder:id,number'])
            ->whereNull('archived_at')
            ->whereNotNull('scheduled_at');

        if ($request->filled('calendar_month')) {
            $start = Carbon::createFromFormat('Y-m', (string) $request->input('calendar_month'))->startOfMonth();
            $query->whereBetween('scheduled_at', [$start, $start->copy()->endOfMonth()]);
        } else {
            if ($request->filled('date_from')) {
                $query->whereDate('scheduled_at', '>=', $request->input('date_from'));
            }

            if ($request->filled('date_to')) {
                $query->whereDate('scheduled_at', '<=', $request->input('date_to'));
            }

            if ($request->filled('date') && ! $request->filled('date_from') && ! $request->filled('date_to')) {
                $query->whereDate('scheduled_at', $request->input('date'));
            }
        }

        if ($request->filled('technician_id')) {
            $query->where('responsible_technician_id', $request->input('technician_id'));
        }

        return $query->orderBy('scheduled_at')->limit(500)->get()->map(function (FieldVisit $visit) use ($withCoords) {
            $row = [
                'id' => $visit->id,
                'status' => $visit->status,
                'sequence' => (int) $visit->sequence,
                'scheduled_at' => $visit->scheduled_at?->toIso8601String(),
                'scheduled_date' => $visit->scheduled_at?->toDateString(),
                'service_order_number' => $visit->serviceOrder?->number,
                'technician_name' => $visit->responsibleTechnician?->partner?->name,
                'responsible_technician_id' => $visit->responsible_technician_id,
            ];

            if ($withCoords && $visit->address) {
                $row['latitude'] = $visit->address->latitude;
                $row['longitude'] = $visit->address->longitude;
                $row['address_label'] = collect([
                    $visit->address->street,
                    $visit->address->city,
                    $visit->address->state,
                ])->filter(fn ($part) => filled($part))->join(', ') ?: null;
            }

            return $row;
        })->all();
    }

    public function reschedule(RescheduleFieldVisitRequest $request, FieldVisit $fieldVisit): RedirectResponse
    {
        $this->authorize('field.dispatch.view');

        $data = $request->validated();

        $fieldVisit->update(['scheduled_at' => $data['scheduled_at']]);
        app(FieldSlaService::class)->applyToVisit($fieldVisit->fresh());

        return back()->with('success', 'Visita reagendada.');
    }

    public function optimize(Request $request, FieldRoutingOrchestrator $orchestrator): RedirectResponse
    {
        $this->authorize('field.dispatch.view');
        $this->requireFieldModule('routing');

        $data = $request->validate([
            'technician_id' => ['required', 'uuid', 'exists:field_technicians,id'],
            'date' => ['required', 'date'],
        ]);

        $preview = $orchestrator->preview([
            'date' => Carbon::parse($data['date'])->toDateString(),
            'technician_id' => $data['technician_id'],
            'start_depot' => 'home',
        ]);

        $orchestrator->apply([
            'date' => $preview['date'],
            'technician_id' => $data['technician_id'],
            'visit_ids' => $preview['suggested_order'],
        ]);

        return back()->with('success', 'Ordem sugerida aplicada (roteirização OSRM).');
    }

    private function applyDefaultTimelineRange(Request $request): void
    {
        if ($request->filled('calendar_month') || $request->filled('date_from') || $request->filled('date_to')) {
            return;
        }

        $request->merge([
            'date_from' => now()->toDateString(),
            'date_to' => now()->addDays(6)->toDateString(),
        ]);
    }

    private function normalizeCalendarMonth(?string $month): string
    {
        if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            return $month;
        }

        return now()->format('Y-m');
    }

    /**
     * @param  list<array<string, mixed>>  $visits
     * @return array{month: string, days: list<array{date: string, visit_count: int}>, items: list<array<string, mixed>>}
     */
    private function buildCalendarGrid(string $month, array $visits): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $daysInMonth = $start->daysInMonth;

        $counts = [];
        foreach ($visits as $visit) {
            $date = $visit['scheduled_date'] ?? null;
            if (! is_string($date) || $date === '') {
                continue;
            }
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }

        $days = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = $start->copy()->day($day)->toDateString();
            $days[] = [
                'date' => $date,
                'visit_count' => $counts[$date] ?? 0,
            ];
        }

        return [
            'month' => $month,
            'days' => $days,
            'items' => $visits,
        ];
    }
}
