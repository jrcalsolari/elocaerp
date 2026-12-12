<?php

namespace App\Services\Commercial;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Services\Status\StatusService;
use Illuminate\Database\Eloquent\Builder;

class CommercialDocumentSummaryService
{
    public function __construct(
        private readonly StatusService $statusService,
    ) {}

    /**
     * Situações de negócio do catálogo (sort_order < 10), na ordem do tenant.
     *
     * @return list<string>
     */
    public function chipKeysFor(EntityType $entityType): array
    {
        $definitions = $this->statusService->getDefinitions($entityType);

        $form = $definitions->filter(function (StatusDefinition $status) {
            if ((int) $status->sort_order >= 10) {
                return false;
            }

            return $status->show_in_listing ?? true;
        });

        $source = $form->isNotEmpty()
            ? $form
            : $definitions->filter(fn (StatusDefinition $status) => $status->show_in_listing ?? true);

        return $source->pluck('key')->values()->all();
    }

    /**
     * @param  list<string>  $statusKeys
     * @return array<string, array{count: int, total: float}>
     */
    public function summarize(Builder $baseQuery, array $statusKeys, ?string $sumColumn = 'total'): array
    {
        $summary = [];

        foreach ($statusKeys as $key) {
            $summary[$key] = $this->bucket($baseQuery, fn (Builder $query) => $query->where('status', $key), $sumColumn);
        }

        $summary['total'] = $this->bucket($baseQuery, fn (Builder $query) => $query, $sumColumn);

        return $summary;
    }

    /**
     * Conta por situação real e aplica o filtro do chip na query da listagem.
     *
     * @return array<string, array{count: int, total: float}>
     */
    public function summarizeAndFilter(Builder $query, ?string $card, EntityType $entityType, ?string $sumColumn = 'total'): array
    {
        $keys = $this->chipKeysFor($entityType);
        $summary = $this->summarize($query, $keys, $sumColumn);
        $this->applyCardFilter($query, $card, $keys);

        return $summary;
    }

    /**
     * @param  list<string>  $allowedKeys
     */
    public function applyCardFilter(Builder $query, ?string $card, array $allowedKeys = []): void
    {
        if ($card === null || $card === '') {
            return;
        }

        if ($allowedKeys !== [] && ! in_array($card, $allowedKeys, true)) {
            return;
        }

        $query->where('status', $card);
    }

    /**
     * @param  callable(Builder): void  $apply
     * @return array{count: int, total: float}
     */
    private function bucket(Builder $baseQuery, callable $apply, ?string $sumColumn = 'total'): array
    {
        $query = clone $baseQuery;
        $apply($query);

        $total = 0.0;
        if ($sumColumn !== null && $sumColumn !== '') {
            $total = (float) (clone $query)->sum($sumColumn);
        }

        return [
            'count' => (clone $query)->count(),
            'total' => $total,
        ];
    }
}
