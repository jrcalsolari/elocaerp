<?php

namespace App\Services\Status;

use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;
use Illuminate\Database\Eloquent\Model;

/**
 * Histórico único de situações (document_status_intervals) para todos os módulos.
 * Idempotente: se o intervalo aberto já é da mesma situação, nada muda.
 */
class StatusHistoryRecorder
{
    public function __construct(private readonly StatusTransitionContext $context) {}

    public function record(Model $record, EntityType $entityType, string $statusKey, ?string $statusDefinitionId): ?DocumentStatusInterval
    {
        $open = $this->openInterval($record);

        if ($open !== null
            && $open->status === $statusKey
            && ($open->status_definition_id === $statusDefinitionId || $statusDefinitionId === null)) {
            return $open;
        }

        if ($open !== null) {
            $this->close($open);
        }

        return DocumentStatusInterval::query()->create([
            'entity_type' => $entityType->value,
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'commercial_document_id' => $record instanceof CommercialDocument ? $record->getKey() : null,
            'status' => $statusKey,
            'status_definition_id' => $statusDefinitionId,
            'status_transition_id' => $this->context->transitionId(),
            'comment' => $this->context->comment(),
            'entered_at' => now(),
            'entered_by_user_id' => $this->context->userId(),
        ]);
    }

    public function openInterval(Model $record): ?DocumentStatusInterval
    {
        $query = DocumentStatusInterval::query()->whereNull('exited_at');

        if ($record instanceof CommercialDocument) {
            $query->where('commercial_document_id', $record->getKey());
        } else {
            $query->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey());
        }

        return $query->latest('entered_at')->first();
    }

    public function closeOpen(Model $record): ?DocumentStatusInterval
    {
        $open = $this->openInterval($record);

        return $open === null ? null : $this->close($open);
    }

    private function close(DocumentStatusInterval $interval): DocumentStatusInterval
    {
        $interval->update([
            'exited_at' => now(),
            'duration_seconds' => (int) $interval->entered_at->diffInSeconds(now()),
        ]);

        return $interval;
    }
}
