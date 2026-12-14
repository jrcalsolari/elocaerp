<?php

namespace App\Http\Controllers\Commercial;

use App\Http\Controllers\Controller;
use App\Http\Requests\Commercial\AvailabilityQueryRequest;
use App\Models\Warehouse;
use App\Services\Commercial\AvailabilityCalendarService;
use App\Services\Commercial\AvailabilityMatrixService;
use App\Services\Commercial\AvailabilityService;
use App\Services\Commercial\RentalAvailabilityGuard;
use App\Services\CustomField\CustomFieldService;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class AvailabilityController extends Controller
{
    public function index(
        AvailabilityQueryRequest $request,
        AvailabilityMatrixService $matrixService,
        CustomFieldService $customFields,
    ): Response {
        $view = $request->input('view') === 'calendar' ? 'calendar' : 'list';
        $startDate = (string) $request->input('start_date', now()->toDateString());
        $endDate = (string) $request->input('end_date', now()->addDays(13)->toDateString());
        $search = $request->input('search');
        $warehouseId = $request->filled('warehouse_id') ? (string) $request->input('warehouse_id') : null;
        $month = (string) $request->input('month', Carbon::parse($startDate)->format('Y-m'));

        $rangeStart = $startDate;
        $rangeEnd = $endDate;

        if ($view === 'calendar') {
            $monthStart = Carbon::parse($month.'-01')->startOfMonth();
            $rangeStart = $monthStart->toDateString();
            $rangeEnd = $monthStart->copy()->endOfMonth()->toDateString();
        }

        $tqlProps = $matrixService->tqlListProps($customFields);

        $matrix = $matrixService->matrix(
            $request,
            $rangeStart,
            $rangeEnd,
            $customFields,
            $warehouseId,
            $search,
            $view === 'calendar',
        );

        $filters = [
            'view' => $view,
            'start_date' => $view === 'list' ? $matrix['start_date'] : $startDate,
            'end_date' => $view === 'list' ? $matrix['end_date'] : $endDate,
            'rent_start' => $request->filled('rent_start') ? (string) $request->input('rent_start') : null,
            'rent_end' => $request->filled('rent_end') ? (string) $request->input('rent_end') : null,
            'search' => $matrix['search'],
            'tql' => $matrix['tql'],
            'warehouse_id' => $warehouseId,
            'month' => $month,
            'page' => $request->integer('page', 1),
            'per_page' => $request->filled('per_page') ? $request->integer('per_page') : null,
            'sort' => $request->input('sort'),
            'direction' => $request->input('direction'),
        ];

        return Inertia::render('Commercial/Availability/Index', [
            'view' => $view,
            'filters' => $filters,
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'matrix' => $matrix,
        ]);
    }

    public function check(AvailabilityQueryRequest $request, AvailabilityService $service)
    {
        return response()->json($service->check(
            (string) $request->input('product_id'),
            (string) $request->input('start_date'),
            (string) $request->input('end_date'),
            $request->filled('warehouse_id') ? (string) $request->input('warehouse_id') : null,
            $request->filled('except_document_id') ? (string) $request->input('except_document_id') : null,
            RentalAvailabilityGuard::MAX_CHECK_DAYS,
        ));
    }

    public function calendar(AvailabilityQueryRequest $request, AvailabilityCalendarService $service)
    {
        if (! $request->expectsJson() && ! $request->header('X-Inertia')) {
            return redirect()->route('availability.index', array_filter([
                'view' => 'calendar',
                'month' => $request->input('month'),
                'product_id' => $request->input('product_id'),
                'warehouse_id' => $request->input('warehouse_id'),
            ]));
        }

        return response()->json($service->calendar(
            (string) $request->input('product_id'),
            $request->input('month', now()->format('Y-m')),
            $request->filled('warehouse_id') ? (string) $request->input('warehouse_id') : null,
        ));
    }
}
