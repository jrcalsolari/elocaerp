<?php

namespace App\Http\Controllers\Field;

use App\Enums\EntityType;
use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Services\Field\FieldRoutingQuotaService;
use App\Support\Field\FieldLimits;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldControlPanelController extends Controller
{
    public function index(Request $request, FieldRoutingQuotaService $routingQuota): Response
    {
        $this->authorize('field.visits.view');

        $date = $request->input('date', now()->toDateString());
        $view = $request->input('view', 'main');
        if (! in_array($view, ['main', 'gantt', 'list', 'map'], true)) {
            $view = 'main';
        }

        $visits = FieldVisit::query()
            ->with([
                'serviceOrder:id,number',
                'responsibleTechnician.partner:id,name',
                'activityType:id,name,color',
                'address:id,latitude,longitude,street,city',
            ])
            ->whereNull('archived_at')
            ->whereDate('scheduled_at', $date)
            ->orderBy('sequence')
            ->orderBy('scheduled_at')
            ->limit(500)
            ->get();

        $statusOf = fn ($v) => $v->status instanceof \BackedEnum ? $v->status->value : (string) $v->status;
        $metrics = [
            'scheduled' => $visits->filter(fn ($v) => ! in_array($statusOf($v), ['completed', 'cancelled', 'impeded'], true))->count(),
            'completed' => $visits->filter(fn ($v) => $statusOf($v) === 'completed')->count(),
            'impeded' => $visits->filter(fn ($v) => $statusOf($v) === 'impeded')->count(),
        ];

        return Inertia::render('Field/ControlPanel/Index', [
            'date' => $date,
            'view' => $view,
            'visits' => $visits,
            'metrics' => $metrics,
            'routing_quota' => array_merge($routingQuota->usage(), [
                'simple_monthly_quota' => FieldLimits::SIMPLE_ROUTING_MONTHLY_QUOTA,
            ]),
            'technicians' => FieldTechnician::query()
                ->whereNull('archived_at')
                ->with('partner:id,name')
                ->get()
                ->map(fn (FieldTechnician $t) => ['id' => $t->id, 'name' => $t->partner?->name])
                ->all(),
            'statusEntity' => EntityType::FieldVisit->value,
        ]);
    }
}
