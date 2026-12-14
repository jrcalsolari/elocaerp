<?php

namespace App\Services\Commercial;

use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Enums\PriceTablePurpose;
use App\Models\Asset;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ServiceActivity;
use App\Models\Warehouse;
use App\Services\Fiscal\BillingCycleGeneratorService;
use App\Services\Fiscal\BillingService;
use App\Services\Operation\RentalOperationalStatusService;
use App\Services\Operation\ShipmentAvailabilityService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Organization\TenantSettingService;
use App\Support\Partner\InactivePartnerGuard;
use App\Support\ProductStockRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RentalService
{
    public function __construct(
        private readonly RentalStateMachine $stateMachine,
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly BillingCycleGeneratorService $billingCycleGenerator,
        private readonly BillingService $billingService,
        private readonly ShipmentAvailabilityService $shipmentAvailability,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CommercialDocument
    {
        // RN-AUD-06 (QA2-COM-022/027): tela, conversão, API, integração e copiloto passam pela mesma regra.
        app(RentalAvailabilityGuard::class)->assertCanSave($data);
        // RN-PAR-05 (QA2-COM-031): parceiro inativo não recebe locação nova.
        InactivePartnerGuard::assertActive($data['partner_id'] ?? null);

        return DB::transaction(function () use ($data) {
            // QA2-COM-070: trava os produtos e relê o saldo livre dentro da transação que grava os compromissos.
            app(RentalAvailabilityGuard::class)->assertCanSaveLocked($data);

            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = app(PricingService::class)->fillMissingUnitPrices($data['items'], PriceTablePurpose::Rental, $data['price_table_id'] ?? null, $data['start_date'] ?? null, $data['end_date'] ?? null, $data['start_date'] ?? $data['issue_date'] ?? null);
            }

            $data = $this->withDefaultBillingSchedule($data);
            $items = $data['items'] ?? [];
            [$metadata, $documentData] = $this->prepareRentalPayload($data);
            // QA2-COM-080: o modelo de cobrança da empresa fica gravado no contrato; mudar a configuração depois não retroage.
            $metadata[BillingCycleGeneratorService::BILLING_MODEL_METADATA_KEY] = $this->billingCycleGenerator->currentPeriodModel();
            $subtotal = $this->calculateSubtotal($items, $data);
            $surcharge = (float) ($data['surcharge_amount'] ?? 0);
            $discount = (float) ($documentData['discount'] ?? 0);
            $branchId = $documentData['branch_id'] ?? null;
            $initialStatus = $this->resolveInitialStatus($data);

            if (! filled($documentData['warehouse_id'] ?? null) && filled($branchId)) {
                $documentData['warehouse_id'] = Warehouse::defaultIdForBranch((string) $branchId);
            }

            $doc = CommercialDocument::query()->create(array_merge($documentData, [
                'type' => CommercialDocumentType::Rental,
                'status' => $initialStatus,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Rental->value, $branchId),
                'subtotal' => $subtotal,
                'discount' => $discount,
                // QA2-COM-035: o frete (ex.: a parte de locação de um orçamento misto) entra no total.
                'total' => max(0, $subtotal + $surcharge + (float) ($documentData['freight_amount'] ?? 0) - $discount),
                'issue_date' => $documentData['issue_date'] ?? now()->toDateString(),
                'start_date' => $documentData['start_date'] ?? $documentData['issue_date'] ?? now()->toDateString(),
                'metadata' => $metadata !== [] ? $metadata : ($documentData['metadata'] ?? null),
            ]));

            $this->syncParties($doc, $data['partner_id'] ?? null, $data['salesperson_id'] ?? null);
            $this->syncItemsAndCommitments($doc, $items, $documentData);

            $doc = $doc->fresh(['items', 'parties', 'commitments']);

            $doc = $this->applyInitialWorkflow($doc, $metadata);
            $this->syncBillingCycles($doc, $metadata, false);

            return $doc->fresh(['items', 'parties', 'commitments', 'billingCycles']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CommercialDocument $doc, array $data): CommercialDocument
    {
        if ($doc->type !== CommercialDocumentType::Rental) {
            throw new InvalidArgumentException('Documento informado não é uma locação.');
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            throw new InvalidArgumentException('Só locações em rascunho podem ser editadas.');
        }

        app(RentalAvailabilityGuard::class)->assertCanSave($data, $doc);
        InactivePartnerGuard::assertActiveOnChange(
            $data['partner_id'] ?? null,
            $doc->parties()->whereIn('role', ['customer', 'client'])->value('partner_id'),
        );

        return DB::transaction(function () use ($doc, $data) {
            app(RentalAvailabilityGuard::class)->assertCanSaveLocked($data, $doc);

            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = app(PricingService::class)->fillMissingUnitPrices($data['items'], PriceTablePurpose::Rental, $data['price_table_id'] ?? null, $data['start_date'] ?? null, $data['end_date'] ?? null, $data['start_date'] ?? $data['issue_date'] ?? null);
            }

            $items = $data['items'] ?? [];
            [$metadata, $documentData] = $this->prepareRentalPayload($data);
            $metadata = $this->keepUnsentMetadata((array) ($doc->metadata ?? []), $metadata, $data);
            $subtotal = $this->calculateSubtotal($items, $data);
            $surcharge = (float) ($data['surcharge_amount'] ?? $metadata['surcharge_amount'] ?? 0);
            $discount = (float) ($documentData['discount'] ?? 0);

            $doc->update(array_merge($documentData, [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => max(0, $subtotal + $surcharge - $discount + (float) (array_key_exists('freight_amount', $documentData) ? $documentData['freight_amount'] : $doc->freight_amount)),
                'metadata' => $metadata !== [] ? $metadata : null,
            ]));

            $doc->parties()->whereIn('role', ['customer', 'client', 'salesperson'])->delete();
            $this->syncParties($doc, $data['partner_id'] ?? null, $data['salesperson_id'] ?? null);

            $doc->commitments()->delete();
            $doc->items()->delete();
            $this->syncItemsAndCommitments($doc, $items, $documentData);
            $this->regeneratePendingBillingCycles($doc->fresh(), $metadata);

            return $doc->fresh(['items', 'parties', 'commitments', 'billingCycles']);
        });
    }

    /**
     * Programa a cobrança de uma locação em andamento que ficou sem ciclos e gera os ciclos pendentes.
     *
     * @param  array<string, mixed>  $schedule
     */
    public function defineBillingSchedule(CommercialDocument $doc, array $schedule): CommercialDocument
    {
        return DB::transaction(function () use ($doc, $schedule) {
            $metadata = [
                ...(array) ($doc->metadata ?? []),
                'invoice_generate_days_before' => 5,
                'billing_frequency' => '1 month',
                'billing_repeat_mode' => 'forever',
                ...array_filter($schedule, fn ($value) => $value !== null && $value !== ''),
            ];

            // O vencimento informado só liga a cobrança: os ciclos seguem o período cobrável (RN-REC-01/06/07).
            $metadata['billing_next_due_date'] ??= $doc->start_date?->toDateString() ?? now()->toDateString();

            $doc->update(['metadata' => $metadata]);
            $this->syncBillingCycles($doc->fresh(), $metadata, false);

            activity()
                ->performedOn($doc)
                ->withProperties(['billing_next_due_date' => $metadata['billing_next_due_date']])
                ->log('Programação de cobrança definida');

            return $doc->fresh(['billingCycles']);
        });
    }

    /**
     * Edição pela rota PUT com só parte dos campos (ex.: copiloto) não apaga o que não foi enviado:
     * chave de metadata ausente do payload (e de todos os campos que a alimentam) mantém o valor gravado.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function keepUnsentMetadata(array $stored, array $metadata, array $data): array
    {
        $sources = [
            'delivery_address' => ['delivery_address', 'delivery_address_detail'],
            'return_location' => ['return_location', 'pickup_address_detail'],
            'payment_method' => ['payment_method', 'payment_method_id'],
            'billing_email' => ['billing_email', 'partner_id'],
            'lc116_code' => ['lc116_code', 'service_activity_id'],
        ];

        foreach ($stored as $key => $value) {
            $inputs = $sources[$key] ?? [$key];
            $sent = collect($inputs)->contains(fn (string $input) => array_key_exists($input, $data));

            if (! $sent) {
                $metadata[$key] = $value;
            }
        }

        return $metadata;
    }

    /**
     * Rascunho editado: agenda e valores dos ciclos seguem o contrato. Só refaz se nenhum ciclo saiu de pendente.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function regeneratePendingBillingCycles(CommercialDocument $doc, array $metadata): void
    {
        if ($doc->billingCycles()->where('status', '!=', 'pending')->exists()) {
            return;
        }

        if (($metadata['operation_type'] ?? 'rental') !== 'rental' || empty($metadata['billing_next_due_date'])) {
            $doc->billingCycles()->delete();

            return;
        }

        $this->billingCycleGenerator->rebuildRentalCycles($doc, 'Ciclos de cobrança recalculados pela edição');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function prepareRentalPayload(array $data): array
    {
        $serviceActivityId = $data['service_activity_id'] ?? null;
        $activity = $serviceActivityId
            ? ServiceActivity::query()->find($serviceActivityId)
            : null;

        $partnerId = $data['partner_id'] ?? null;
        $billingEmail = $data['billing_email'] ?? null;
        $paymentMethodId = $data['payment_method_id'] ?? null;

        if (! $billingEmail && $partnerId) {
            $billingEmail = Partner::query()->whereKey($partnerId)->value('email');
        }

        $paymentMethodName = $data['payment_method'] ?? null;
        if ($paymentMethodId && ! $paymentMethodName) {
            $paymentMethodName = PaymentMethod::query()->whereKey($paymentMethodId)->value('name');
        }

        $deliveryDetail = $this->normalizeAddressDetail($data['delivery_address_detail'] ?? null);
        $pickupDetail = $this->normalizeAddressDetail($data['pickup_address_detail'] ?? null);

        $metadata = array_filter([
            'delivery_address' => $data['delivery_address'] ?? $this->formatAddressDetail($deliveryDetail),
            'delivery_address_detail' => $deliveryDetail,
            'delivery_scheduled_date' => $data['delivery_scheduled_date'] ?? null,
            'delivery_scheduled_time' => $data['delivery_scheduled_time'] ?? null,
            'pickup_address_detail' => $pickupDetail,
            'pickup_scheduled_date' => $data['pickup_scheduled_date'] ?? null,
            'pickup_scheduled_time' => $data['pickup_scheduled_time'] ?? null,
            'payment_method' => $paymentMethodName,
            'payment_method_id' => $paymentMethodId,
            'usage_location' => $data['usage_location'] ?? null,
            'usage_location_ibge' => $data['usage_location_ibge'] ?? null,
            'return_location' => $data['return_location'] ?? $this->formatAddressDetail($pickupDetail),
            'usage_partner_address_id' => $data['usage_partner_address_id'] ?? null,
            'delivery_partner_address_id' => $data['delivery_partner_address_id'] ?? null,
            'return_partner_address_id' => $data['return_partner_address_id'] ?? null,
            'recurrence_cycle_days' => $data['recurrence_cycle_days'] ?? null,
            'billing_next_due_date' => $data['billing_next_due_date'] ?? null,
            'invoice_generate_days_before' => $data['invoice_generate_days_before'] ?? null,
            'billing_frequency' => $data['billing_frequency'] ?? null,
            'billing_repeat_mode' => $data['billing_repeat_mode'] ?? null,
            'billing_repeat_until' => $data['billing_repeat_until'] ?? null,
            'billing_repeat_count' => $data['billing_repeat_count'] ?? null,
            'billing_email_mode' => $data['billing_email_mode'] ?? null,
            'cost_center_id' => $data['cost_center_id'] ?? null,
            'chart_of_account_id' => $data['chart_of_account_id'] ?? null,
            'surcharge_amount' => $data['surcharge_amount'] ?? null,
            'billing_email' => $billingEmail,
            'deposit_amount' => $data['deposit_amount'] ?? null,
            'guarantee_notes' => $data['guarantee_notes'] ?? null,
            'additional_services' => $data['additional_services'] ?? null,
            'additional_service_amount' => $data['additional_service_amount'] ?? null,
            'service_activity_id' => $serviceActivityId,
            'lc116_code' => $activity?->service_code ?? ($data['lc116_code'] ?? null),
            'operation_type' => $data['operation_type'] ?? 'rental',
            'allocation_mode' => $data['allocation_mode'] ?? null,
            'requires_approval' => $data['requires_approval'] ?? false,
            'generate_first_invoice' => (bool) ($data['generate_first_invoice'] ?? false),
            'generate_contract' => $data['generate_contract'] ?? false,
            'request_signature' => $data['request_signature'] ?? false,
            'create_separation' => $data['create_separation'] ?? false,
        ], fn ($value) => $value !== null && $value !== '' && $value !== false);

        unset(
            $data['items'],
            $data['partner_id'],
            $data['salesperson_id'],
            $data['salesperson'],
            $data['sales_channel'],
            $data['delivery_address'],
            $data['delivery_address_detail'],
            $data['delivery_scheduled_date'],
            $data['delivery_scheduled_time'],
            $data['pickup_address_detail'],
            $data['pickup_scheduled_date'],
            $data['pickup_scheduled_time'],
            $data['payment_method'],
            $data['payment_method_id'],
            $data['usage_location'],
            $data['usage_location_ibge'],
            $data['return_location'],
            $data['usage_partner_address_id'],
            $data['delivery_partner_address_id'],
            $data['return_partner_address_id'],
            $data['recurrence_cycle_days'],
            $data['billing_next_due_date'],
            $data['invoice_generate_days_before'],
            $data['billing_frequency'],
            $data['billing_repeat_mode'],
            $data['billing_repeat_until'],
            $data['billing_repeat_count'],
            $data['billing_email_mode'],
            $data['cost_center_id'],
            $data['chart_of_account_id'],
            $data['surcharge_amount'],
            $data['billing_email'],
            $data['initial_status'],
            $data['generate_first_invoice'],
            $data['deposit_amount'],
            $data['guarantee_notes'],
            $data['additional_services'],
            $data['additional_service_amount'],
            $data['service_activity_id'],
            $data['lc116_code'],
            $data['operation_type'],
            $data['allocation_mode'],
            $data['requires_approval'],
            $data['generate_contract'],
            $data['request_signature'],
            $data['create_separation'],
        );

        return [$metadata, $data];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $data
     */
    private function calculateSubtotal(array $items, array $data = []): float
    {
        $itemsTotal = collect($items)->sum(
            fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)),
        );

        return $itemsTotal + (float) ($data['additional_service_amount'] ?? 0);
    }

    private function syncParties(CommercialDocument $doc, ?string $partnerId, ?string $salespersonId): void
    {
        if ($partnerId) {
            $doc->attachParty($partnerId, 'customer');
        }

        $doc->attachParty($salespersonId, 'salesperson');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $documentData
     */
    private function syncItemsAndCommitments(CommercialDocument $doc, array $items, array $documentData): void
    {
        foreach ($items as $index => $item) {
            if (empty($item['product_id'])) {
                continue;
            }

            $doc->items()->create([
                'product_id' => $item['product_id'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'] ?? 1,
                'unit_price' => $item['unit_price'] ?? 0,
                'total' => $item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0),
                'sort_order' => $index,
            ]);

            $startDate = $documentData['start_date'] ?? $doc->start_date;
            $endDate = $documentData['end_date'] ?? $doc->end_date;

            if (empty($startDate)) {
                continue;
            }

            $assetIds = collect($item['asset_ids'] ?? [])
                ->filter()
                ->values()
                ->all();

            if ($assetIds === [] && ! empty($item['asset_id'])) {
                $assetIds = [$item['asset_id']];
            }

            if ($assetIds !== []) {
                foreach ($assetIds as $assetId) {
                    $reservation = $doc->commitments()->create([
                        'reservation_product_id' => $item['product_id'],
                        'asset_id' => $assetId,
                        'commitment_type' => CommitmentType::Rental->value,
                        'availability_type' => AvailabilityType::Reserved->value,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'operational_quantity' => 1,
                        'status' => 'active',
                    ]);
                    $reservation->items()->create([
                        'product_id' => $item['product_id'],
                        'asset_id' => $assetId,
                        'quantity' => 1,
                    ]);
                }

                continue;
            }

            $qty = $item['quantity'] ?? 1;
            $reservation = $doc->commitments()->create([
                'reservation_product_id' => $item['product_id'],
                'asset_id' => null,
                'commitment_type' => CommitmentType::Rental->value,
                'availability_type' => AvailabilityType::Reserved->value,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'operational_quantity' => $qty,
                'status' => 'active',
            ]);
            $reservation->items()->create([
                'product_id' => $item['product_id'],
                'quantity' => $qty,
            ]);
        }
    }

    public function transition(CommercialDocument $doc, string $to): CommercialDocument
    {
        if ($doc->type !== CommercialDocumentType::Rental) {
            throw new InvalidArgumentException('Documento informado não é uma locação.');
        }

        if (in_array($to, ['partially_shipped', 'active', 'partially_returned'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Envio e retorno mudam a situação da locação. Use Enviar ou Retornar.',
            ]);
        }

        // QA2-COM-072: renovar não é só mudar a situação (prendia a locação em "Em renovação").
        if ($to === 'renewing') {
            throw ValidationException::withMessages([
                'status' => 'Use Renovar e informe a nova data de fim da locação.',
            ]);
        }

        if ($to === 'completed') {
            $inPossession = (float) app(RentalOperationalStatusService::class)->progress($doc)['in_possession'];

            if ($inPossession > 0.0001) {
                throw ValidationException::withMessages([
                    'status' => 'Ainda há equipamento com o cliente. Registre o retorno antes de encerrar a locação.',
                ]);
            }
        }

        if ($to === 'draft') {
            $this->assertCanReopen($doc);
        }

        return DB::transaction(function () use ($doc, $to) {
            $updated = $this->stateMachine->transition($doc, $to);

            if ($to === 'approved') {
                $this->generateFirstInvoiceOnApprovalIfRequested($updated);
            }

            return $updated;
        });
    }

    /** Situações em que a locação pode ser renovada ("Em renovação" fica para destravar as antigas). */
    public const RENEWABLE_STATUSES = ['active', 'partially_shipped', 'partially_returned', 'renewing'];

    public function canRenew(CommercialDocument $doc): bool
    {
        $status = $doc->status instanceof CommercialDocumentStatus ? $doc->status->value : (string) $doc->status;

        return $doc->type === CommercialDocumentType::Rental && in_array($status, self::RENEWABLE_STATUSES, true);
    }

    /**
     * QA2-COM-072 (RN-REC-02 a 05, decisão de 2026-12-14): prorroga a locação até a nova data de fim.
     * O modo vem da configuração da empresa: estender a data ou registrar um termo aditivo numerado (que guarda os
     * termos do contrato assinado em `metadata.original_contract`, sem sobrescrevê-los). O valor do período renovado
     * é o informado ou, sem ele, o valor diário do contrato vezes os dias acrescidos. Os compromissos de reserva e os
     * ciclos ainda não faturados acompanham a nova data; a locação volta a Ativo se estava "Em renovação".
     */
    public function renew(CommercialDocument $doc, string $newEndDate, ?float $extensionAmount = null, ?string $notes = null): CommercialDocument
    {
        if (! $this->canRenew($doc)) {
            throw ValidationException::withMessages([
                'end_date' => 'Só locação em andamento (Ativo, parcialmente enviada ou retornada) pode ser renovada.',
            ]);
        }

        $newEnd = CarbonImmutable::parse($newEndDate)->startOfDay();
        $currentEnd = $doc->end_date ? CarbonImmutable::parse($doc->end_date)->startOfDay() : null;
        $reference = $currentEnd ?? CarbonImmutable::parse($doc->start_date ?? now())->startOfDay();

        if ($newEnd->lte($reference)) {
            throw ValidationException::withMessages([
                'end_date' => 'A nova data de fim deve ser posterior a '.$reference->format('d/m/Y').'.',
            ]);
        }

        if ($extensionAmount !== null && $extensionAmount < 0) {
            throw ValidationException::withMessages(['amount' => 'O valor do período renovado não pode ser negativo.']);
        }

        $this->assertRenewalAvailability($doc, $reference->addDay()->toDateString(), $newEnd->toDateString());

        return DB::transaction(function () use ($doc, $newEnd, $currentEnd, $reference, $extensionAmount, $notes) {
            $locked = CommercialDocument::query()->whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $mode = app(TenantSettingService::class)->rentalBillingSettings()['renewal_mode'];
            $addedDays = $reference->diffInDays($newEnd) + ($currentEnd === null ? 1 : 0);
            $amount = round($extensionAmount ?? $this->billingCycleGenerator->contractDailyRate($locked) * $addedDays, 2);
            $metadata = (array) ($locked->metadata ?? []);
            $renewals = (array) ($metadata['renewals'] ?? []);

            $entry = [
                'mode' => $mode,
                'previous_end_date' => $currentEnd?->toDateString(),
                'new_end_date' => $newEnd->toDateString(),
                'added_days' => $addedDays,
                'previous_total' => round((float) $locked->total, 2),
                'extension_amount' => $amount,
                'new_total' => round((float) $locked->total + $amount, 2),
                'amount_informed' => $extensionAmount !== null,
                'notes' => filled($notes) ? trim((string) $notes) : null,
                'renewed_at' => now()->toIso8601String(),
                'renewed_by' => auth()->id(),
            ];

            if ($mode === TenantSettingService::RENTAL_RENEWAL_ADDENDUM) {
                $metadata['original_contract'] ??= [
                    'start_date' => $locked->start_date?->toDateString(),
                    'end_date' => $currentEnd?->toDateString(),
                    'subtotal' => round((float) $locked->subtotal, 2),
                    'total' => round((float) $locked->total, 2),
                    'captured_at' => now()->toIso8601String(),
                ];
                $entry['addendum_number'] = collect($renewals)->where('mode', TenantSettingService::RENTAL_RENEWAL_ADDENDUM)->count() + 1;
            }

            $metadata['renewals'] = [...$renewals, $entry];

            $locked->update([
                'end_date' => $newEnd->toDateString(),
                'subtotal' => round((float) $locked->subtotal + $amount, 2),
                'total' => $entry['new_total'],
                'metadata' => $metadata,
            ]);

            $locked->commitments()
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->where(function ($query) use ($currentEnd) {
                    $currentEnd === null
                        ? $query->whereNull('end_date')
                        : $query->whereNull('end_date')->orWhereDate('end_date', $currentEnd->toDateString());
                })
                ->update(['end_date' => $newEnd->toDateString()]);

            $status = $locked->status instanceof CommercialDocumentStatus ? $locked->status->value : (string) $locked->status;

            if ($status === 'renewing') {
                $locked = $this->stateMachine->transition($locked, 'active');
            }

            activity()
                ->performedOn($locked)
                ->withProperties($entry)
                ->log(isset($entry['addendum_number'])
                    ? "Termo aditivo nº {$entry['addendum_number']}: locação prorrogada até {$newEnd->format('d/m/Y')}"
                    : "Locação renovada até {$newEnd->format('d/m/Y')}");

            $this->billingCycleGenerator->rebuildRentalCycles($locked->fresh(), 'Ciclos de cobrança recalculados pela renovação');

            return $locked->fresh(['items', 'parties', 'commitments', 'billingCycles']);
        });
    }

    /**
     * O período acrescido precisa de saldo livre para os mesmos itens (outro contrato pode ter reservado o equipamento).
     */
    private function assertRenewalAvailability(CommercialDocument $doc, string $from, string $to): void
    {
        $doc->loadMissing('items.product');

        $items = $doc->items
            ->map(fn ($item) => [
                'product_id' => (string) $item->product_id,
                'quantity' => (float) $item->quantity,
                'is_service' => (bool) ($item->product?->is_service ?? false),
            ])
            ->values()
            ->all();

        $violations = app(RentalAvailabilityGuard::class)->violations($items, $from, $to, $doc->warehouse_id, $doc);

        if ($violations !== []) {
            throw ValidationException::withMessages([
                'end_date' => 'Sem saldo livre para renovar até a nova data: '.collect($violations)->first(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function applyInitialWorkflow(CommercialDocument $doc, array $metadata): CommercialDocument
    {
        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if (($metadata['requires_approval'] ?? false) && $status === CommercialDocumentStatus::Draft->value) {
            return $this->stateMachine->transition($doc, 'pending');
        }

        return $doc;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveInitialStatus(array $data): string
    {
        return CommercialDocumentStatus::Draft->value;
    }

    private function assertCanReopen(CommercialDocument $doc): void
    {
        $from = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if ($from !== 'approved') {
            return;
        }

        $shipped = (float) app(RentalOperationalStatusService::class)->progress($doc)['shipped'];

        if ($shipped > 0.0001) {
            throw ValidationException::withMessages([
                'status' => 'Não é possível reabrir: já há envio registrado nesta locação.',
            ]);
        }

        $hasInvoicedCycle = BillingCycle::query()
            ->where('commercial_document_id', $doc->id)
            ->where('status', 'invoiced')
            ->exists();

        if ($hasInvoicedCycle) {
            throw ValidationException::withMessages([
                'status' => 'Não é possível reabrir: já existe ciclo de cobrança faturado.',
            ]);
        }
    }

    private function generateFirstInvoiceOnApprovalIfRequested(CommercialDocument $doc): void
    {
        $metadata = $doc->metadata ?? [];

        if (! ($metadata['generate_first_invoice'] ?? false)) {
            return;
        }

        $cycle = BillingCycle::query()
            ->where('commercial_document_id', $doc->id)
            ->where('status', 'pending')
            ->orderBy('cycle_number')
            ->first();

        if ($cycle === null) {
            return;
        }

        try {
            $this->billingService->generateFromCycle($cycle);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /** @var list<string> */
    private const ASSET_ASSIGNMENT_STATUSES = [
        'approved',
        'pending_signature',
        'signed',
        'reserved',
        'in_preparation',
    ];

    /**
     * @param  list<array{product_id: string, asset_ids: list<string>}>  $items
     */
    public function assignAssets(CommercialDocument $doc, array $items): CommercialDocument
    {
        if ($doc->type !== CommercialDocumentType::Rental) {
            throw new InvalidArgumentException('Documento informado não é uma locação.');
        }

        $settings = app(TenantSettingService::class)->rentalAssetSelection();

        if (! $settings['enabled'] || $settings['required']) {
            throw new InvalidArgumentException('Atribuição tardia de bens não está habilitada.');
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if (! in_array($status, self::ASSET_ASSIGNMENT_STATUSES, true)) {
            throw new InvalidArgumentException('Bens só podem ser definidos após aprovação e antes do envio.');
        }

        return DB::transaction(function () use ($doc, $items) {
            $doc->load(['items', 'commitments']);

            foreach ($items as $assignment) {
                $this->assignProductAssets(
                    $doc,
                    (string) $assignment['product_id'],
                    array_values(array_filter($assignment['asset_ids'] ?? [])),
                );
            }

            $metadata = $doc->metadata ?? [];
            $metadata['allocation_mode'] = $this->resolveAllocationMode($doc) ?? ($metadata['allocation_mode'] ?? 'generic');
            $doc->update(['metadata' => $metadata]);

            return $doc->fresh(['items', 'parties', 'commitments']);
        });
    }

    /**
     * @param  list<string>  $assetIds
     */
    private function assignProductAssets(CommercialDocument $doc, string $productId, array $assetIds): void
    {
        if ($assetIds === []) {
            return;
        }

        $product = Product::query()->find($productId);

        if ($product === null || ! ProductStockRules::hasRentalFleet($product)) {
            throw new InvalidArgumentException('Produto informado não possui frota de locação.');
        }

        $unassignedQuantity = (float) $doc->commitments()
            ->where('reservation_product_id', $productId)
            ->whereNull('asset_id')
            ->sum('operational_quantity');

        if (count($assetIds) > $unassignedQuantity) {
            throw new InvalidArgumentException('Quantidade de bens excede o pendente de alocação.');
        }

        $alreadyAssigned = $doc->commitments()
            ->whereNotNull('asset_id')
            ->pluck('asset_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        foreach ($assetIds as $assetId) {
            if (in_array((string) $assetId, $alreadyAssigned, true)) {
                throw new InvalidArgumentException('Um dos bens já está vinculado a esta locação.');
            }

            $asset = Asset::query()->find($assetId);

            if ($asset === null) {
                throw new InvalidArgumentException('Bem informado não encontrado.');
            }

            $belongsToProduct = $asset->product_id === $productId;

            if (! $belongsToProduct) {
                throw new InvalidArgumentException('Bem informado não pertence ao produto.');
            }

            $this->shipmentAvailability->assertAssetAssignable($asset, $doc);
        }

        $remaining = $unassignedQuantity - count($assetIds);

        $doc->commitments()
            ->where('reservation_product_id', $productId)
            ->whereNull('asset_id')
            ->delete();

        if ($remaining > 0) {
            $reservation = $doc->commitments()->create([
                'reservation_product_id' => $productId,
                'asset_id' => null,
                'commitment_type' => CommitmentType::Rental->value,
                'availability_type' => AvailabilityType::Reserved->value,
                'start_date' => $doc->start_date,
                'end_date' => $doc->end_date,
                'operational_quantity' => $remaining,
                'status' => 'active',
            ]);
            $reservation->items()->create([
                'product_id' => $productId,
                'quantity' => $remaining,
            ]);
        }

        foreach ($assetIds as $assetId) {
            $reservation = $doc->commitments()->create([
                'reservation_product_id' => $productId,
                'asset_id' => $assetId,
                'commitment_type' => CommitmentType::Rental->value,
                'availability_type' => AvailabilityType::Reserved->value,
                'start_date' => $doc->start_date,
                'end_date' => $doc->end_date,
                'operational_quantity' => 1,
                'status' => 'active',
            ]);
            $reservation->items()->create([
                'product_id' => $productId,
                'asset_id' => $assetId,
                'quantity' => 1,
            ]);
        }
    }

    private function resolveAllocationMode(CommercialDocument $doc): ?string
    {
        $doc->loadMissing(['items.product', 'commitments']);

        $hasSerialized = false;
        $allAssigned = true;

        foreach ($doc->items as $item) {
            $product = $item->product;

            if ($product === null || ! ProductStockRules::hasRentalFleet($product)) {
                continue;
            }

            $hasSerialized = true;
            $slots = max(1, (int) round((float) $item->quantity));
            $assigned = $doc->commitments
                ->where('reservation_product_id', $item->product_id)
                ->whereNotNull('asset_id')
                ->count();

            if ($assigned < $slots) {
                $allAssigned = false;
            }
        }

        if (! $hasSerialized) {
            return null;
        }

        return $allAssigned ? 'specific' : 'generic';
    }

    /**
     * Cobrança padrão da locação, a mesma que o formulário da tela já traz preenchida: 1º vencimento em 30 dias,
     * mensal, fatura gerada 5 dias antes. Só vale quando o pedido não trouxe o campo (ex.: copiloto, API); quem
     * envia o vencimento vazio escolheu não programar cobrança.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaultBillingSchedule(array $data): array
    {
        if (($data['operation_type'] ?? 'rental') !== 'rental' || array_key_exists('billing_next_due_date', $data)) {
            return $data;
        }

        return [
            ...$data,
            'billing_next_due_date' => now()->addDays(30)->toDateString(),
            'invoice_generate_days_before' => $data['invoice_generate_days_before'] ?? 5,
            'billing_frequency' => $data['billing_frequency'] ?? '1 month',
            'billing_repeat_mode' => $data['billing_repeat_mode'] ?? 'forever',
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function syncBillingCycles(CommercialDocument $doc, array $metadata, bool $generateFirstInvoice): void
    {
        if (($metadata['operation_type'] ?? 'rental') !== 'rental') {
            return;
        }

        if (empty($metadata['billing_next_due_date'])) {
            return;
        }

        $cycles = $this->billingCycleGenerator->generateFromRentalMetadata($doc, $metadata);

        if (! $generateFirstInvoice || $cycles === []) {
            return;
        }

        try {
            $this->billingService->generateFromCycle($cycles[0]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>|null  $detail
     * @return array<string, mixed>|null
     */
    private function normalizeAddressDetail(?array $detail): ?array
    {
        if ($detail === null) {
            return null;
        }

        $normalized = array_filter([
            'zip_code' => $detail['zip_code'] ?? null,
            'street' => $detail['street'] ?? null,
            'number' => $detail['number'] ?? null,
            'complement' => $detail['complement'] ?? null,
            'neighborhood' => $detail['neighborhood'] ?? null,
            'city' => $detail['city'] ?? null,
            'state' => $detail['state'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @param  array<string, mixed>|null  $detail
     */
    private function formatAddressDetail(?array $detail): ?string
    {
        if ($detail === null) {
            return null;
        }

        $line1 = trim(implode(', ', array_filter([
            $detail['street'] ?? null,
            $detail['number'] ?? null,
            $detail['complement'] ?? null,
        ])));

        $line2 = trim(implode(' — ', array_filter([
            $detail['neighborhood'] ?? null,
            isset($detail['city'], $detail['state']) ? "{$detail['city']}/{$detail['state']}" : null,
        ])));

        $cep = filled($detail['zip_code'] ?? null) ? "CEP {$detail['zip_code']}" : null;

        $text = trim(implode("\n", array_filter([$line1, $line2, $cep])));

        return $text !== '' ? $text : null;
    }
}
