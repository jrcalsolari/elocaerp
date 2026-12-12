<?php

namespace App\Services\Field;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FieldVisitStatus;
use App\Events\Field\FieldVisitUpdated;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\FieldVisitStatusEvent;
use App\Models\User;
use App\Services\Cockpit\CockpitBroadcastService;
use App\Services\Organization\TenantSettingService;
use App\Services\Status\StatusService;
use App\Support\Field\FieldLimits;
use App\Support\Field\FieldMobileSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FieldVisitService
{
    public function __construct(
        private readonly StatusService $statusService,
        private readonly FieldSlaService $sla,
        private readonly FieldPushNotificationService $push,
    ) {}

    /**
     * @param  list<string>  $secondaryTechnicianIds
     */
    public function create(CommercialDocument $serviceOrder, array $data, ?User $actor = null): FieldVisit
    {
        $this->assertServiceOrder($serviceOrder);

        return DB::transaction(function () use ($serviceOrder, $data, $actor) {
            CommercialDocument::query()->whereKey($serviceOrder->id)->lockForUpdate()->firstOrFail();

            $count = FieldVisit::query()
                ->where('commercial_document_id', $serviceOrder->id)
                ->count();

            if ($count >= FieldLimits::MAX_VISITS_PER_SERVICE_ORDER) {
                throw new InvalidArgumentException('Limite de visitas por O.S. atingido.');
            }

            $status = FieldVisitStatus::tryFrom((string) ($data['status'] ?? ''))
                ?? (isset($data['scheduled_at']) ? FieldVisitStatus::Scheduled : FieldVisitStatus::Pending);

            $sequence = $count + 1;
            $technicianId = $data['responsible_technician_id'] ?? null;
            $scheduledAt = $data['scheduled_at'] ?? null;
            if ($technicianId && $scheduledAt) {
                $dayMax = FieldVisit::query()
                    ->where('responsible_technician_id', $technicianId)
                    ->whereDate('scheduled_at', Carbon::parse($scheduledAt)->toDateString())
                    ->max('sequence');
                if ($dayMax !== null) {
                    $sequence = max($sequence, (int) $dayMax + 1);
                }
            }

            $visit = FieldVisit::query()->create([
                'commercial_document_id' => $serviceOrder->id,
                'field_activity_type_id' => $data['field_activity_type_id'] ?? $serviceOrder->field_activity_type_id,
                'partner_address_id' => $data['partner_address_id'] ?? $serviceOrder->partner_address_id,
                'sequence' => $sequence,
                'status' => $status->value,
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'responsible_technician_id' => $data['responsible_technician_id'] ?? null,
                'return_of_visit_id' => $data['return_of_visit_id'] ?? null,
            ]);

            $this->syncSecondaries($visit, $data['secondary_technician_ids'] ?? []);
            $this->recordEvent($visit, null, $status->value, $actor, $data);
            $this->sla->applyToVisit($visit, $serviceOrder);
            $this->broadcast($visit);

            return $visit->fresh(['responsibleTechnician.partner', 'secondaryTechnicians.partner']);
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function transition(
        FieldVisit $visit,
        FieldVisitStatus $to,
        ?User $actor = null,
        bool $fromMobile = false,
        array $context = [],
    ): FieldVisit {
        $fromKey = (string) $visit->status;
        $from = FieldVisitStatus::tryFrom($fromKey);

        if ($fromKey === $to->value) {
            return $visit;
        }

        if (! $this->statusService->isValid(EntityType::FieldVisit, $to->value)) {
            throw new InvalidArgumentException('Situação inválida para visita.');
        }

        $this->assertTransitionAllowed($from, $to, $fromMobile, $actor, $visit);

        app(FieldVisitAgendaOrderService::class)->assertMayStartVisit($visit, $fromMobile, $to);

        if ($to === FieldVisitStatus::Completed) {
            $this->assertCompletionRequirements($visit);
        }

        return DB::transaction(function () use ($visit, $fromKey, $to, $actor, $context) {
            $visit->status = $to->value;
            if ($to === FieldVisitStatus::Impeded) {
                $visit->impediment_notes = $context['impediment_notes'] ?? $visit->impediment_notes;
            }
            $visit->save();

            $this->recordEvent($visit, $fromKey, $to->value, $actor, $context);

            if ($to === FieldVisitStatus::Impeded && ! empty($context['schedule_return'])) {
                $this->createReturnVisit($visit, $context, $actor);
            }

            $this->sla->applyToVisit($visit->fresh());
            $this->broadcast($visit);

            $fresh = $visit->fresh();
            if ($to === FieldVisitStatus::Completed) {
                app(FieldVisitPostCompletionService::class)->handle($fresh);
            }

            return $fresh;
        });
    }

    public function sign(FieldVisit $visit, string $signaturePayload): FieldVisit
    {
        $visit->update([
            'customer_signature' => $signaturePayload,
            'signed_at' => now(),
        ]);
        $this->broadcast($visit->fresh());

        return $visit->fresh();
    }

    private function broadcast(FieldVisit $visit): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        FieldVisitUpdated::dispatch($visit, (string) tenant('id'));
        $this->push->notifyVisitUpdated($visit);
        app(CockpitBroadcastService::class)->dispatchTab('campo');
    }

    public function markDeliveryViewed(FieldVisit $visit): FieldVisit
    {
        if ($visit->delivery_received_at === null) {
            $visit->delivery_received_at = now();
        }
        $visit->delivery_viewed_at = now();
        $visit->save();

        return $visit;
    }

    private function createReturnVisit(FieldVisit $impeded, array $context, ?User $actor): FieldVisit
    {
        return $this->create($impeded->serviceOrder, [
            'field_activity_type_id' => $impeded->field_activity_type_id,
            'partner_address_id' => $impeded->partner_address_id,
            'scheduled_at' => $context['return_scheduled_at'] ?? null,
            'responsible_technician_id' => $impeded->responsible_technician_id,
            'return_of_visit_id' => $impeded->id,
        ], $actor);
    }

    private function assertServiceOrder(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::ServiceOrder) {
            throw new InvalidArgumentException('Documento não é ordem de serviço.');
        }
    }

    /**
     * @param  list<string>  $secondaryIds
     */
    private function syncSecondaries(FieldVisit $visit, array $secondaryIds): void
    {
        $secondaryIds = array_values(array_unique(array_filter($secondaryIds)));

        if (count($secondaryIds) > FieldLimits::MAX_SECONDARY_TECHNICIANS) {
            throw new InvalidArgumentException('Limite de colaboradores secundários atingido.');
        }

        $visit->secondaryTechnicians()->sync($secondaryIds);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function recordEvent(
        FieldVisit $visit,
        ?string $from,
        string $to,
        ?User $actor,
        array $context,
    ): void {
        FieldVisitStatusEvent::query()->create([
            'field_visit_id' => $visit->id,
            'from_status' => $from,
            'to_status' => $to,
            'tenant_member_id' => $context['tenant_member_id'] ?? null,
            'field_technician_id' => $context['field_technician_id'] ?? $visit->responsible_technician_id,
            'latitude' => $context['latitude'] ?? null,
            'longitude' => $context['longitude'] ?? null,
            'distance_to_site_meters' => $context['distance_to_site_meters'] ?? null,
            'metadata' => array_filter([
                'user_id' => $actor?->id,
                'source' => $context['source'] ?? 'panel',
            ]),
        ]);
    }

    private function assertCompletionRequirements(FieldVisit $visit): void
    {
        $enforce = (bool) app(TenantSettingService::class)->get(FieldMobileSettings::KEY_ENFORCE_COMPLETION, true);
        if (! $enforce) {
            return;
        }

        app(FieldVisitCompletionGuard::class)->assertCanComplete($visit);
    }

    private function assertTransitionAllowed(
        ?FieldVisitStatus $from,
        FieldVisitStatus $to,
        bool $fromMobile,
        ?User $actor,
        FieldVisit $visit,
    ): void {
        if ($from !== null && $from->isTerminal()) {
            throw new InvalidArgumentException('Visita já encerrada.');
        }

        if ($fromMobile && $actor !== null) {
            $technician = app(FieldTechnicianResolver::class)->forUser($actor);
            if ($technician !== null
                && $visit->responsible_technician_id !== null
                && $visit->responsible_technician_id !== $technician->id) {
                throw new InvalidArgumentException('No app, apenas o colaborador responsável pode alterar a visita.');
            }
        }
    }
}
