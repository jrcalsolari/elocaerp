<?php

namespace App\Services\Field;

use App\Enums\FieldVisitStatus;
use App\Models\Asset;
use App\Models\FieldFormTemplate;
use App\Models\FieldPending;
use App\Models\FieldSyncOperationReceipt;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FieldVisitAttachment;
use App\Models\FieldVisitGeofenceEvent;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class FieldSyncPushService
{
    public const KINDS = [
        'transition',
        'pending',
        'expense',
        'attachment',
        'comment',
        'form_submit',
        'sign',
        'order_line',
        'geofence',
        'storage_consume',
        'equipment_install',
        'quotation',
    ];

    public function __construct(
        private readonly FieldVisitService $visits,
        private readonly FieldExpenseService $expenses,
        private readonly FieldFormService $forms,
        private readonly FieldTechnicianResolver $technicians,
        private readonly FieldMobileBackpackConsumeService $backpackConsume,
        private readonly FieldMobileEquipmentInstallService $equipmentInstall,
        private readonly FieldMobileQuotationService $quotations,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $operations
     * @return list<array<string, mixed>>
     */
    public function push(Request $request, array $operations): array
    {
        $technician = $this->technicians->forUser($request->user());
        $results = [];

        foreach ($operations as $index => $op) {
            $kind = $op['kind'] ?? 'transition';
            $opId = $op['op_id'] ?? null;

            if (! in_array($kind, self::KINDS, true)) {
                throw ValidationException::withMessages([
                    "operations.{$index}.kind" => ["Tipo de operação não suportado: {$kind}"],
                ]);
            }

            $receipt = $this->findReceipt($technician, $opId);
            if ($receipt !== null) {
                $results[] = array_filter([
                    'kind' => $receipt->kind,
                    'id' => $receipt->result_id,
                    'duplicate' => true,
                ]);

                continue;
            }

            $result = match ($kind) {
                'transition' => $this->pushTransition($request, $technician, $op, $index),
                'pending' => $this->pushPending($technician, $op, $index),
                'expense' => $this->pushExpense($request, $technician, $op, $index),
                'attachment' => $this->pushAttachment($technician, $op, $index),
                'comment' => $this->pushComment($technician, $op, $index),
                'form_submit' => $this->pushFormSubmit($request, $technician, $op, $index),
                'sign' => $this->pushSign($technician, $op, $index),
                'order_line' => $this->pushOrderLine($technician, $op, $index),
                'geofence' => $this->pushGeofence($technician, $op, $index),
                'storage_consume' => $this->pushStorageConsume($request, $technician, $op, $index),
                'equipment_install' => $this->pushEquipmentInstall($technician, $op, $index),
                'quotation' => $this->pushQuotation($technician, $op, $index),
            };

            $results[] = $result;
            $this->recordReceipt($technician, $opId, $kind, $result['id'] ?? null);
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushTransition(Request $request, ?FieldTechnician $technician, array $op, int $index): array
    {
        $visitId = $op['id'] ?? null;
        $status = $op['status'] ?? null;
        if (! $visitId || ! $status) {
            throw ValidationException::withMessages([
                "operations.{$index}" => ['Transição offline exige id e status.'],
            ]);
        }
        $visit = FieldVisit::query()->findOrFail($visitId);
        $to = FieldVisitStatus::from($status);
        $context = array_merge($op['context'] ?? [], $this->mobileContext($request));

        try {
            $this->visits->transition($visit, $to, $request->user(), true, $context);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'operations' => ["Visita {$visit->id}: {$exception->getMessage()}"],
            ]);
        }

        $fresh = $visit->fresh();
        $status = $fresh->status;
        $statusValue = $status instanceof \BackedEnum ? $status->value : (string) $status;

        return ['kind' => 'transition', 'id' => $visit->id, 'status' => $statusValue];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushPending(?FieldTechnician $technician, array $op, int $index): array
    {
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $pending = FieldPending::query()->create([
            'commercial_document_id' => $visit->commercial_document_id,
            'field_visit_id' => $visit->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'status' => 'open',
        ]);

        return ['kind' => 'pending', 'id' => $pending->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushExpense(Request $request, ?FieldTechnician $technician, array $op, int $index): array
    {
        if ($technician === null) {
            throw ValidationException::withMessages([
                "operations.{$index}" => ['Colaborador de campo não vinculado.'],
            ]);
        }
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:500'],
            'receipt_image' => ['nullable', 'string', 'max:500000'],
            'expense_kind' => ['nullable', Rule::in(['expense', 'reimbursement'])],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $amount = (float) $validated['amount'];
        $expense = $this->expenses->create([
            'field_visit_id' => $visit->id,
            'field_technician_id' => $technician->id,
            'amount' => $amount,
            'description' => $validated['description'] ?? null,
            'receipt_image' => $validated['receipt_image'] ?? null,
            'status' => 'submitted',
            'expense_kind' => $validated['expense_kind'] ?? 'expense',
        ], [[
            'commercial_document_id' => $visit->commercial_document_id,
            'field_visit_id' => $visit->id,
            'amount' => $amount,
            'share_percent' => 100,
        ]]);

        return ['kind' => 'expense', 'id' => $expense->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushAttachment(?FieldTechnician $technician, array $op, int $index): array
    {
        if ($technician === null) {
            throw ValidationException::withMessages([
                "operations.{$index}" => ['Colaborador de campo não vinculado.'],
            ]);
        }
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'image_data' => ['required', 'string', 'max:800000'],
            'caption' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $mime = 'image/jpeg';
        if (str_starts_with($validated['image_data'], 'data:')
            && preg_match('/^data:([^;]+);base64,/', $validated['image_data'], $matches)) {
            $mime = $matches[1];
        }

        $attachment = FieldVisitAttachment::query()->create([
            'field_visit_id' => $visit->id,
            'caption' => $validated['caption'] ?? null,
            'mime' => $mime,
            'image_data' => $validated['image_data'],
            'field_technician_id' => $technician->id,
        ]);

        return ['kind' => 'attachment', 'id' => $attachment->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushComment(?FieldTechnician $technician, array $op, int $index): array
    {
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'body' => ['required', 'string', 'max:5000'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $comment = $visit->comments()->create([
            'body' => $validated['body'],
            'user_id' => null,
            'user_name' => $technician?->partner?->name ?? 'App campo',
        ]);

        return ['kind' => 'comment', 'id' => $comment->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushFormSubmit(Request $request, ?FieldTechnician $technician, array $op, int $index): array
    {
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'field_form_template_id' => ['required', 'uuid', Rule::exists('field_form_templates', 'id')],
            'answers' => ['required', 'array'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $template = FieldFormTemplate::query()->findOrFail($validated['field_form_template_id']);
        $submission = $this->forms->submit($visit, $template, 'mobile_sync', $validated['answers']);

        return ['kind' => 'form_submit', 'id' => $submission->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushSign(?FieldTechnician $technician, array $op, int $index): array
    {
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'customer_signature' => ['required', 'string', 'max:500000'],
            'signer_name' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $visit->update([
            'customer_signature' => $validated['customer_signature'],
            'signed_at' => now(),
        ]);

        return ['kind' => 'sign', 'id' => $visit->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushOrderLine(?FieldTechnician $technician, array $op, int $index): array
    {
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'commercial_intent' => ['required', Rule::in(['sale', 'service', 'rental'])],
            'quantity' => ['required', 'numeric', 'min:0.0001', 'max:99999'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'line_id' => ['nullable', 'uuid'],
            'delete' => ['sometimes', 'boolean'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $lines = app(FieldMobileOrderLineService::class);

        if ($validated['delete'] ?? false) {
            $lineId = $validated['line_id'] ?? null;
            if (! $lineId) {
                throw ValidationException::withMessages([
                    "operations.{$index}" => ['Exclusão de linha exige line_id.'],
                ]);
            }
            $lines->delete($technician, $visit, $lineId);

            return ['kind' => 'order_line', 'id' => $lineId, 'deleted' => true];
        }

        $item = $lines->upsert($technician, $validated);

        return ['kind' => 'order_line', 'id' => $item['id']];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushGeofence(?FieldTechnician $technician, array $op, int $index): array
    {
        if ($technician === null) {
            throw ValidationException::withMessages([
                "operations.{$index}" => ['Colaborador de campo não vinculado.'],
            ]);
        }
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'event' => ['required', Rule::in(['entry', 'exit'])],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'recorded_at' => ['nullable', 'date'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $event = FieldVisitGeofenceEvent::query()->create([
            'field_visit_id' => $visit->id,
            'field_technician_id' => $technician->id,
            'event' => $validated['event'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'recorded_at' => $validated['recorded_at'] ?? now(),
        ]);

        return ['kind' => 'geofence', 'id' => $event->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushStorageConsume(Request $request, ?FieldTechnician $technician, array $op, int $index): array
    {
        if ($technician === null) {
            throw ValidationException::withMessages(["operations.{$index}" => ['Colaborador de campo não vinculado.']]);
        }
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $product = Product::query()->findOrFail($validated['product_id']);
        $movement = $this->backpackConsume->consume(
            $technician,
            $visit,
            $product,
            (float) $validated['quantity'],
            $request->user()?->id,
        );

        return ['kind' => 'storage_consume', 'id' => $movement->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushEquipmentInstall(?FieldTechnician $technician, array $op, int $index): array
    {
        if ($technician === null) {
            throw ValidationException::withMessages(["operations.{$index}" => ['Colaborador de campo não vinculado.']]);
        }
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'asset_id' => ['required', 'uuid', Rule::exists('assets', 'id')],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $asset = Asset::query()->findOrFail($validated['asset_id']);
        $link = $this->equipmentInstall->install($technician, $visit, $asset);

        return ['kind' => 'equipment_install', 'id' => $link->id];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function pushQuotation(?FieldTechnician $technician, array $op, int $index): array
    {
        if ($technician === null) {
            throw ValidationException::withMessages(["operations.{$index}" => ['Colaborador de campo não vinculado.']]);
        }
        $payload = $op['payload'] ?? [];
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'title' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $doc = $this->quotations->createForVisit($technician, $visit, $validated, $validated['title'] ?? null);

        return ['kind' => 'quotation', 'id' => $doc->id];
    }

    private function findReceipt(?FieldTechnician $technician, ?string $opId): ?FieldSyncOperationReceipt
    {
        if ($opId === null || $technician === null) {
            return null;
        }

        return FieldSyncOperationReceipt::query()
            ->where('field_technician_id', $technician->id)
            ->where('op_id', $opId)
            ->first();
    }

    private function recordReceipt(?FieldTechnician $technician, ?string $opId, string $kind, ?string $resultId): void
    {
        if ($opId === null || $technician === null) {
            return;
        }

        try {
            FieldSyncOperationReceipt::query()->create([
                'field_technician_id' => $technician->id,
                'op_id' => $opId,
                'kind' => $kind,
                'result_id' => $resultId,
            ]);
        } catch (QueryException) {
        }
    }

    private function assertTechnicianOwnsVisit(?FieldTechnician $technician, FieldVisit $visit): void
    {
        if ($technician === null || $visit->responsible_technician_id !== $technician->id) {
            throw ValidationException::withMessages([
                'field_visit_id' => ['Visita não pertence ao colaborador logado.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mobileContext(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $technician = $this->technicians->forUser($user);

        return array_filter([
            'tenant_member_id' => $user?->getKey(),
            'field_technician_id' => $technician?->id,
            'source' => 'mobile_sync',
        ]);
    }
}
