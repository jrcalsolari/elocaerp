<?php

namespace App\Services\Status;

use App\Models\StatusDefinition;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Rede de segurança do par (status, status_definition_id) em todo model com HasStatusDefinition.
 *
 * - Código legado que grava só `status` (estado base) recebe a situação padrão daquela base.
 * - Formulário/importação que grava a chave de uma situação própria do tenant em `status`
 *   é convertido para (status = base da situação, status_definition_id = situação).
 * - Quem escolhe só a situação (status_definition_id) leva junto o estado base dela.
 * - Toda mudança fica no histórico único (StatusHistoryRecorder).
 *
 * Assim os ~90 pontos que gravam status direto continuam coerentes enquanto migram para o motor.
 */
class RecordStatusSynchronizer
{
    /** @var array<string, bool> */
    private static array $tablesReady = [];

    public function __construct(
        private readonly StatusModuleRegistry $modules,
        private readonly StatusCatalogRepository $catalog,
        private readonly StatusHistoryRecorder $history,
        private readonly StatusTransitionContext $context,
    ) {}

    public static function resetReadiness(): void
    {
        self::$tablesReady = [];
    }

    public function beforeSave(Model $record): void
    {
        if (! $this->ready($record)) {
            return;
        }

        $entityType = $this->modules->entityTypeForRecord($record);
        $statusKey = $this->statusKeyOf($record);

        if ($entityType === null || $statusKey === null) {
            return;
        }

        $chosen = $this->catalog->findById($record->getAttribute('status_definition_id'));

        if ($chosen !== null && $chosen->entityTypeValue() !== $entityType->value) {
            $chosen = null;
        }

        if ($chosen !== null) {
            $statusChanged = $record->isDirty('status');
            $definitionChanged = $record->isDirty('status_definition_id');

            if ($chosen->baseKey() === $statusKey) {
                return;
            }

            if ($definitionChanged && ! $statusChanged) {
                $record->setAttribute('status', $chosen->baseKey());

                return;
            }

            if ($chosen->key === $statusKey) {
                $record->setAttribute('status', $chosen->baseKey());

                return;
            }
        }

        $byKey = $this->catalog->find($entityType, $statusKey, activeOnly: false);

        if ($byKey !== null && $byKey->baseKey() !== $statusKey && $byKey->base_status !== null) {
            $record->setAttribute('status', $byKey->baseKey());
            $record->setAttribute('status_definition_id', $byKey->getKey());

            return;
        }

        $preferred = $this->catalog->findById($this->context->preferredDefinitionId());

        if ($preferred !== null && $preferred->entityTypeValue() === $entityType->value && $preferred->baseKey() === $statusKey) {
            $record->setAttribute('status_definition_id', $preferred->getKey());

            return;
        }

        $record->setAttribute('status_definition_id', $this->catalog->baseDefault($entityType, $statusKey)?->getKey());
    }

    public function afterSave(Model $record): void
    {
        if (! $this->ready($record)) {
            return;
        }

        if (! $record->wasRecentlyCreated && ! $record->wasChanged(['status', 'status_definition_id'])) {
            return;
        }

        $module = $this->modules->forRecord($record);
        $statusKey = $this->statusKeyOf($record);

        if ($module === null || $statusKey === null || ! $module->recordsHistory()) {
            return;
        }

        $this->history->record($record, $module->entityType(), $statusKey, $record->getAttribute('status_definition_id'));
    }

    public function definitionFor(Model $record): ?StatusDefinition
    {
        return $this->catalog->findById($record->getAttribute('status_definition_id'));
    }

    private function ready(Model $record): bool
    {
        $table = $record->getTable();

        return self::$tablesReady[$table] ??= Schema::hasColumn($table, 'status_definition_id')
            && Schema::hasColumn('status_definitions', 'base_status')
            && Schema::hasColumn('document_status_intervals', 'subject_id');
    }

    private function statusKeyOf(Model $record): ?string
    {
        $status = $record->getAttribute('status');

        if ($status instanceof \BackedEnum) {
            return (string) $status->value;
        }

        return $status === null || $status === '' ? null : (string) $status;
    }
}
