<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketOccurrenceType;
use App\Enums\TicketOccurrenceVisibility;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\TicketDetail;
use App\Models\TicketOccurrence;
use App\Models\TicketStageInterval;
use App\Models\User;
use App\Services\Attachment\AttachmentService;
use App\Services\Automation\AgentDomainEventBridge;
use App\Services\Notifications\UserNotifier;
use App\Services\Organization\DocumentSequenceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    /** @var list<string> */
    public const ACTIVE_RENTAL_STATUSES = [
        'active',
        'partially_shipped',
        'partially_returned',
        'renewing',
    ];

    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly SlaCalculator $slaCalculator,
        private readonly AttachmentService $attachmentService,
        private readonly ServiceOrderService $serviceOrderService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $openingFiles
     */
    public function create(array $data, array $openingFiles = []): CommercialDocument
    {
        $ticket = DB::transaction(function () use ($data, $openingFiles) {
            $branch = Branch::query()->findOrFail($data['branch_id']);
            abort_unless($branch->active, 422, 'Filial inativa.');

            $partnerId = $data['partner_id'] ?? null;
            $parentId = $data['parent_id'] ?? null;
            $assetId = $data['asset_id'] ?? null;
            $productId = $data['product_id'] ?? null;

            if ($parentId) {
                $this->assertValidRentalLink($parentId, $partnerId);
            }

            if ($parentId && ($assetId || $productId)) {
                $this->assertEquipmentOnRental($parentId, $assetId, $productId);
            }

            $subject = $data['subject'] ?? null;
            $metadata = array_filter(['subject' => $subject]);

            $ticket = CommercialDocument::query()->create([
                'type' => CommercialDocumentType::Ticket,
                'status' => TicketStatus::Open->value,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Ticket->value, $branch->id),
                'branch_id' => $branch->id,
                'parent_id' => $parentId,
                'asset_id' => $assetId,
                'issue_date' => now()->toDateString(),
                'notes' => $data['description'] ?? $data['notes'] ?? null,
                'metadata' => $metadata !== [] ? $metadata : null,
                'created_by' => Auth::id(),
            ]);

            if ($partnerId) {
                $ticket->attachParty($partnerId, 'customer');
            }

            if ($productId) {
                $ticket->items()->create([
                    'product_id' => $productId,
                    'quantity' => 1,
                    'unit_price' => 0,
                    'total' => 0,
                    'sort_order' => 0,
                ]);
            }

            $details = new TicketDetail([
                'category' => $data['category'] ?? TicketCategory::Other->value,
                'priority' => $data['priority'] ?? TicketPriority::Medium->value,
                'channel' => $data['channel'] ?? TicketChannel::Internal->value,
                'assigned_to' => $data['assigned_to'] ?? null,
                'requester_name' => $data['requester_name'] ?? null,
                'requester_email' => $data['requester_email'] ?? null,
                'operational_commitment_id' => $data['operational_commitment_id'] ?? null,
                'current_stage_entered_at' => now(),
            ]);

            $this->slaCalculator->applyDueDates($ticket, $details, $branch);
            $ticket->ticketDetails()->save($details);

            $this->openStageInterval($ticket, TicketStatus::Open, Auth::id());

            if ($openingFiles !== []) {
                $this->attachmentService->storeMany($ticket, $openingFiles, 'opening');
            }

            return $ticket->fresh([
                'parties.partner',
                'asset.product',
                'parent',
                'branch',
                'ticketDetails',
                'items.product',
            ]);
        });

        app(UserNotifier::class)->dispatch(
            'ticket.created',
            'Chamado aberto',
            $ticket->number ? "Chamado {$ticket->number} registrado." : 'Novo chamado registrado.',
            route('operation.tickets.show', $ticket),
            auth()->id(),
        );

        app(AgentDomainEventBridge::class)->fire('ticket.created', $ticket);

        return $ticket;
    }

    public function transition(CommercialDocument $ticket, TicketStatus $to, ?string $userId = null): CommercialDocument
    {
        $this->assertTicket($ticket);

        return DB::transaction(function () use ($ticket, $to, $userId) {
            $from = TicketStatus::tryFrom((string) $ticket->status) ?? TicketStatus::Open;

            if ($from === $to) {
                return $ticket;
            }

            if (! in_array($to->value, $from->allowedTransitions(), true)) {
                throw ValidationException::withMessages([
                    'status' => "Transição não permitida: {$from->label()} → {$to->label()}.",
                ]);
            }

            $closedInterval = $this->closeCurrentStageInterval($ticket);

            $ticket->update(['status' => $to->value]);
            $details = $ticket->ticketDetails;
            $details->current_stage_entered_at = now();

            if ($to === TicketStatus::Resolved) {
                $details->resolved_at = now();
            }

            if ($to === TicketStatus::Closed) {
                $details->closed_at = now();
            }

            if ($to === TicketStatus::InProgress && $from === TicketStatus::Resolved) {
                $details->reopen_count = ($details->reopen_count ?? 0) + 1;
                $details->resolved_at = null;
                $details->closed_at = null;
                $this->recordOccurrence($ticket, TicketOccurrenceType::Reopen, 'Chamado reaberto.', $userId);
            }

            $details->save();

            if ($to === TicketStatus::InProgress && ! $details->first_responded_at) {
                $details->update(['first_responded_at' => now()]);
            }

            $this->openStageInterval($ticket, $to, $userId);

            $durationLabel = $closedInterval
                ? $this->formatDuration((int) $closedInterval->duration_seconds)
                : null;

            $this->recordOccurrence(
                $ticket,
                TicketOccurrenceType::StatusChange,
                $durationLabel
                    ? "Situação alterada de {$from->label()} para {$to->label()} (permaneceu {$durationLabel} em {$from->label()})."
                    : "Situação alterada de {$from->label()} para {$to->label()}.",
                $userId,
                metadata: [
                    'from' => $from->value,
                    'to' => $to->value,
                    'duration_seconds' => $closedInterval?->duration_seconds,
                ],
            );

            return $ticket->fresh(['ticketDetails', 'stageIntervals']);
        });
    }

    public function assign(CommercialDocument $ticket, ?string $assigneeId, ?string $userId = null): CommercialDocument
    {
        $this->assertTicket($ticket);

        $ticket->ticketDetails()->update(['assigned_to' => $assigneeId]);

        $this->recordOccurrence(
            $ticket,
            TicketOccurrenceType::Assignment,
            $assigneeId ? "Responsável atribuído (#{$assigneeId})." : 'Responsável removido.',
            $userId,
        );

        if ($ticket->status === TicketStatus::Open->value) {
            return $this->transition($ticket, TicketStatus::InProgress, $userId);
        }

        return $ticket->fresh(['ticketDetails']);
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function addOccurrence(
        CommercialDocument $ticket,
        string $body,
        TicketOccurrenceVisibility $visibility = TicketOccurrenceVisibility::Internal,
        array $files = [],
        ?string $userId = null,
    ): TicketOccurrence {
        $this->assertTicket($ticket);

        return DB::transaction(function () use ($ticket, $body, $visibility, $files, $userId) {
            $occurrence = $this->recordOccurrence(
                $ticket,
                TicketOccurrenceType::Comment,
                $body,
                $userId,
                $visibility,
            );

            if ($files !== []) {
                $this->attachmentService->storeMany($occurrence, $files, 'documents');
            }

            $details = $ticket->ticketDetails;

            if (
                $visibility === TicketOccurrenceVisibility::Public
                && $details
                && ! $details->first_responded_at
            ) {
                $details->update(['first_responded_at' => now()]);
            }

            if ($ticket->status === TicketStatus::Open->value) {
                $this->transition($ticket, TicketStatus::InProgress, $userId);
            }

            return $occurrence->fresh(['attachments']);
        });
    }

    public function convertToServiceOrder(CommercialDocument $ticket, ?string $userId = null): CommercialDocument
    {
        $this->assertTicket($ticket);

        if ($ticket->serviceOrderChild()->exists()) {
            throw ValidationException::withMessages([
                'service_order' => 'Este chamado já possui uma ordem de serviço vinculada.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $userId) {
            $ticket->loadMissing(['asset.product', 'parties']);
            $partner = $ticket->parties->firstWhere('role', 'customer')
                ?? $ticket->parties->firstWhere('role', 'client');

            $order = $this->serviceOrderService->create([
                'branch_id' => $ticket->branch_id,
                'partner_id' => $partner?->partner_id,
                'asset_id' => $ticket->asset_id,
                'notes' => $ticket->notes ?: ($ticket->metadata['subject'] ?? null),
                'parent_id' => $ticket->id,
                'number' => $this->documentSequenceService->allocate(
                    CommercialDocumentType::ServiceOrder->value,
                    $ticket->branch_id,
                ),
                'equipments' => $ticket->asset_id ? [[
                    'name' => $ticket->asset?->product?->name ?? 'Equipamento',
                    'serial' => $ticket->asset?->serial_number ?? $ticket->asset?->asset_tag,
                    'asset_id' => $ticket->asset_id,
                    'defects' => $ticket->notes,
                ]] : [[
                    'name' => 'Chamado '.$ticket->number,
                    'defects' => $ticket->notes,
                ]],
            ]);

            $this->recordOccurrence(
                $ticket,
                TicketOccurrenceType::OsCreated,
                'Ordem de serviço '.$order->number.' gerada.',
                $userId,
                metadata: ['service_order_id' => $order->id, 'service_order_number' => $order->number],
            );

            if ($ticket->status !== TicketStatus::InProgress->value) {
                $this->transition($ticket, TicketStatus::InProgress, $userId);
            }

            return $order->fresh(['asset', 'parties.partner']);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function unifiedAttachments(CommercialDocument $ticket): array
    {
        $this->assertTicket($ticket);

        $ticket->load(['attachments', 'ticketOccurrences.attachments']);

        $items = [];

        foreach ($ticket->attachmentsIn('opening')->get() as $attachment) {
            $items[] = [
                ...$attachment->toArray(),
                'origin' => 'opening',
                'origin_label' => 'Abertura',
                'occurrence_id' => null,
            ];
        }

        foreach ($ticket->ticketOccurrences as $occurrence) {
            $label = 'Ocorrência · '.$occurrence->occurred_at->timezone('America/Sao_Paulo')->format('d/m H:i');
            if ($occurrence->user_name) {
                $label .= ' · '.$occurrence->user_name;
            }

            foreach ($occurrence->attachments as $attachment) {
                $items[] = [
                    ...$attachment->toArray(),
                    'origin' => 'occurrence',
                    'origin_label' => $label,
                    'occurrence_id' => $occurrence->id,
                ];
            }
        }

        return $items;
    }

    /**
     * @return array<string, array{seconds: int, label: string}>
     */
    public function stageBreakdown(CommercialDocument $ticket): array
    {
        $this->assertTicket($ticket);

        $breakdown = [];
        foreach (TicketStatus::cases() as $status) {
            $breakdown[$status->value] = ['seconds' => 0, 'label' => $status->label()];
        }

        $intervals = $ticket->stageIntervals()->get();

        foreach ($intervals as $interval) {
            $key = $interval->status instanceof TicketStatus ? $interval->status->value : (string) $interval->status;
            $seconds = $interval->isOpen()
                ? (int) $interval->entered_at->diffInSeconds(now())
                : (int) ($interval->duration_seconds ?? 0);

            $breakdown[$key]['seconds'] += $seconds;
        }

        foreach ($breakdown as $key => $row) {
            $breakdown[$key]['label'] = $this->formatDuration($row['seconds']);
        }

        return $breakdown;
    }

    private function assertTicket(CommercialDocument $ticket): void
    {
        if ($ticket->type !== CommercialDocumentType::Ticket) {
            abort(404);
        }
    }

    private function assertValidRentalLink(string $rentalId, ?string $partnerId): void
    {
        $rental = CommercialDocument::query()->find($rentalId);

        if (! $rental || $rental->type !== CommercialDocumentType::Rental) {
            throw ValidationException::withMessages(['parent_id' => 'Contrato inválido.']);
        }

        if (! in_array((string) $rental->status, self::ACTIVE_RENTAL_STATUSES, true)) {
            throw ValidationException::withMessages(['parent_id' => 'Contrato não está ativo operacionalmente.']);
        }

        if ($partnerId) {
            $linked = $rental->parties()
                ->where('partner_id', $partnerId)
                ->whereIn('role', ['customer', 'client'])
                ->exists();

            if (! $linked) {
                throw ValidationException::withMessages(['parent_id' => 'Contrato não pertence ao cliente informado.']);
            }
        }
    }

    private function assertEquipmentOnRental(?string $rentalId, ?string $assetId, ?string $productId): void
    {
        if (! $rentalId) {
            return;
        }

        $rental = CommercialDocument::query()
            ->with(['items', 'commitments'])
            ->find($rentalId);

        if (! $rental) {
            return;
        }

        if ($assetId) {
            $onRental = $rental->commitments->contains(fn ($c) => $c->asset_id === $assetId)
                || $rental->asset_id === $assetId;

            if (! $onRental) {
                throw ValidationException::withMessages(['asset_id' => 'Equipamento não pertence ao contrato.']);
            }
        }

        if ($productId) {
            $onRental = $rental->items->contains(fn ($i) => $i->product_id === $productId);

            if (! $onRental) {
                throw ValidationException::withMessages(['product_id' => 'Produto não pertence ao contrato.']);
            }
        }
    }

    private function openStageInterval(CommercialDocument $ticket, TicketStatus $status, ?string $userId): TicketStageInterval
    {
        return TicketStageInterval::query()->create([
            'commercial_document_id' => $ticket->id,
            'status' => $status->value,
            'entered_at' => now(),
            'entered_by_user_id' => $userId,
        ]);
    }

    private function closeCurrentStageInterval(CommercialDocument $ticket): ?TicketStageInterval
    {
        $open = TicketStageInterval::query()
            ->where('commercial_document_id', $ticket->id)
            ->whereNull('exited_at')
            ->first();

        if (! $open) {
            return null;
        }

        $open->update([
            'exited_at' => now(),
            'duration_seconds' => (int) $open->entered_at->diffInSeconds(now()),
        ]);

        return $open->fresh();
    }

    private function recordOccurrence(
        CommercialDocument $ticket,
        TicketOccurrenceType $type,
        ?string $body,
        ?string $userId = null,
        TicketOccurrenceVisibility $visibility = TicketOccurrenceVisibility::Internal,
        array $metadata = [],
    ): TicketOccurrence {
        $user = $userId ? User::query()->find($userId) : Auth::user();

        return TicketOccurrence::query()->create([
            'commercial_document_id' => $ticket->id,
            'type' => $type->value,
            'body' => $body,
            'user_id' => $user?->id ?? $userId,
            'user_name' => $user?->name ?? Auth::user()?->name,
            'visibility' => $visibility->value,
            'metadata' => $metadata !== [] ? $metadata : null,
            'occurred_at' => now(),
        ]);
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return "{$seconds}s";
        }

        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return "{$minutes}min";
        }

        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        return $rem > 0 ? "{$hours}h {$rem}min" : "{$hours}h";
    }
}
