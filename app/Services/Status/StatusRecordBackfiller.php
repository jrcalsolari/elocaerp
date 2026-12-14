<?php

namespace App\Services\Status;

use App\Models\StatusDefinition;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preenche status_definition_id dos registros existentes (idempotente, em lotes).
 *
 * - status com a chave de uma situação própria do tenant → status = base da situação + status_definition_id;
 * - status com a chave de um estado base → situação padrão da base;
 * - status sem cadastro → relatado (não é alterado).
 */
class StatusRecordBackfiller
{
    private const CHUNK = 1000;

    public function __construct(
        private readonly StatusModuleRegistry $modules,
        private readonly StatusCatalogRepository $catalog,
    ) {}

    /**
     * @return array<string, array{converted: int, linked: int, unknown: array<string, int>}>
     */
    public function backfill(?string $entityType = null): array
    {
        $report = [];

        foreach ($this->modules->all() as $type => $module) {
            if ($entityType !== null && $entityType !== $type) {
                continue;
            }

            $table = $module->recordTable();

            if ($table === null || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'status_definition_id')) {
                continue;
            }

            $report[$type] = $this->backfillModule($module, $table);
        }

        return $report;
    }

    /**
     * @return array{converted: int, linked: int, unknown: array<string, int>}
     */
    private function backfillModule(StatusModuleDefinition $module, string $table): array
    {
        $definitions = $this->catalog->forEntity($module->entityType(), activeOnly: false);
        $converted = 0;
        $linked = 0;

        foreach ($definitions as $definition) {
            if ($definition->base_status === null || $definition->baseKey() === $definition->key) {
                continue;
            }

            $converted += $this->updateInChunks(
                $module,
                $table,
                fn (Builder $query) => $query->where('status', $definition->key),
                ['status' => $definition->baseKey(), 'status_definition_id' => $definition->getKey()],
            );
        }

        foreach ($module->baseStates() as $base) {
            $default = $this->catalog->baseDefault($module->entityType(), $base->key);

            if (! $default instanceof StatusDefinition) {
                continue;
            }

            $linked += $this->updateInChunks(
                $module,
                $table,
                fn (Builder $query) => $query->where('status', $base->key)->whereNull('status_definition_id'),
                ['status_definition_id' => $default->getKey()],
            );
        }

        $unknown = $module->scopeRecords(DB::table($table))
            ->whereNull('status_definition_id')
            ->whereNotNull('status')
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        return ['converted' => $converted, 'linked' => $linked, 'unknown' => $unknown];
    }

    /**
     * @param  callable(Builder): Builder  $constraint
     * @param  array<string, mixed>  $values
     */
    private function updateInChunks(StatusModuleDefinition $module, string $table, callable $constraint, array $values): int
    {
        $total = 0;

        do {
            $ids = $constraint($module->scopeRecords(DB::table($table)))
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $total += DB::table($table)->whereIn('id', $ids)->update($values);
        } while (count($ids) === self::CHUNK);

        return $total;
    }
}
