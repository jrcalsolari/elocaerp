<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\FieldVisitStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FieldVisit;
use App\Models\PartnerAddress;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldPushNotificationService;
use App\Services\Field\FieldRoutingOrchestrator;
use App\Services\Field\FieldVisitService;
use App\Services\Operation\ServiceOrderService;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldVisitMobilePresenter;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FieldMobileDispatchApiController extends Controller
{
    public function store(
        Request $request,
        ServiceOrderService $orders,
        FieldVisitService $visits,
        FieldPushNotificationService $push,
    ): JsonResponse {
        $this->authorize('field.dispatch.view');
        $this->authorize('operation.service_orders.create');

        $data = $request->validate([
            'partner_id' => ['required', 'uuid', Rule::exists('partners', 'id')],
            'partner_address_id' => ['nullable', 'uuid', Rule::exists('partner_addresses', 'id')],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')],
            'field_activity_type_id' => ['nullable', 'uuid', Rule::exists('field_activity_types', 'id')],
            'scheduled_at' => ['required', 'date'],
            'responsible_technician_id' => ['required', 'uuid', Rule::exists('field_technicians', 'id')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($data['partner_address_id'])) {
            $addressPartnerId = PartnerAddress::query()
                ->whereKey($data['partner_address_id'])
                ->value('partner_id');
            if ($addressPartnerId !== $data['partner_id']) {
                throw ValidationException::withMessages([
                    'partner_address_id' => ['O endereço não pertence ao cliente selecionado.'],
                ]);
            }
        }

        $branchId = $data['branch_id']
            ?? Branch::query()->where('active', true)->orderBy('name')->value('id');

        if ($branchId === null) {
            throw ValidationException::withMessages([
                'branch_id' => ['Nenhuma filial ativa disponível.'],
            ]);
        }

        $order = $orders->create([
            'branch_id' => $branchId,
            'partner_id' => $data['partner_id'],
            'partner_address_id' => $data['partner_address_id'] ?? null,
            'field_activity_type_id' => $data['field_activity_type_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'items' => [],
        ]);

        $visit = $visits->create($order, [
            'partner_address_id' => $data['partner_address_id'] ?? null,
            'field_activity_type_id' => $data['field_activity_type_id'] ?? null,
            'scheduled_at' => $data['scheduled_at'],
            'responsible_technician_id' => $data['responsible_technician_id'],
            'status' => FieldVisitStatus::Scheduled->value,
        ], $request->user());

        $visit->load([
            'serviceOrder',
            'activityType',
            'address.partner',
            'responsibleTechnician.partner',
        ]);

        if ($visit->responsibleTechnician !== null) {
            $push->notifyTechnician(
                $visit->responsibleTechnician,
                'Nova visita atribuída',
                'O.S. '.($visit->serviceOrder?->number ?? '—'),
                [
                    'type' => 'field.visit.assigned',
                    'visit_id' => $visit->id,
                    'commercial_document_id' => $visit->commercial_document_id,
                ],
            );
        }

        return response()->json([
            'data' => FieldVisitMobilePresenter::listItem($visit),
            'service_order' => [
                'id' => $order->id,
                'number' => $order->number,
            ],
        ], 201);
    }

    public function optimize(Request $request, FieldRoutingOrchestrator $orchestrator, TenantSettingService $settings): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        if (! $settings->get(FieldModuleRegistry::SETTING_PREFIX.'routing', false)) {
            return response()->json(['message' => 'Módulo de roteirização não habilitado.'], 422);
        }

        $data = $request->validate([
            'technician_id' => ['required', 'uuid', 'exists:field_technicians,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'technician_ids' => ['nullable', 'array'],
            'technician_ids.*' => ['uuid', 'exists:field_technicians,id'],
            'advanced' => ['nullable', 'boolean'],
            'preview_only' => ['nullable', 'boolean'],
        ]);

        $input = [
            'date' => $data['date'],
            'technician_id' => $data['technician_id'],
            'technician_ids' => $data['technician_ids'] ?? [$data['technician_id']],
            'advanced' => (bool) ($data['advanced'] ?? false),
            'start_depot' => 'home',
        ];

        if (! empty($data['preview_only'])) {
            return response()->json($orchestrator->preview($input));
        }

        $preview = $orchestrator->preview($input);
        $applyPayload = [
            'date' => $data['date'],
            'technician_id' => $data['technician_id'],
            'visit_ids' => $preview['suggested_order'],
        ];
        if (! empty($preview['assignments'])) {
            $applyPayload['assignments'] = $preview['assignments'];
        }
        $result = $orchestrator->apply($applyPayload);

        return response()->json([
            'ok' => true,
            'ordered_count' => $result['reordered'],
            'metrics' => $preview['metrics'],
        ]);
    }

    public function calendar(Request $request): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'technician_id' => ['sometimes', 'nullable', 'uuid', 'exists:field_technicians,id'],
        ]);

        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->startOfDay();
        if ($from->diffInDays($to) > 31) {
            throw ValidationException::withMessages([
                'to' => ['Intervalo máximo de 31 dias.'],
            ]);
        }

        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $date = $day->toDateString();
            $query = FieldVisit::query()->whereNull('archived_at')->whereDate('scheduled_at', $date);
            if (! empty($data['technician_id'])) {
                $query->where('responsible_technician_id', $data['technician_id']);
            }
            $days[] = array_merge(['date' => $date], FieldVisitMobilePresenter::summarizeDay($query));
        }

        return response()->json(['data' => $days]);
    }
}
