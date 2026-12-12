<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryEntityTool implements Tool
{
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        return "Consulta {$this->spec->label} com os MESMOS filtros da listagem da tela (busca livre e TQL). "
            .'Use para listar, contar, achar um registro antes de alterar e checar duplicidade antes de criar.'
            .($this->spec->statusEntity !== null
                ? ' Retorna by_status (totais por situação) e status_label em cada linha: ao responder, mostre sempre status_label, nunca a chave técnica.'
                : '')
            .($this->spec->sumColumns !== []
                ? ' Retorna totals (somas calculadas pelo servidor sobre TODOS os registros do filtro, não só as linhas devolvidas'
                    .($this->spec->statusEntity !== null ? ', também por situação em by_status' : '')
                    .'): use esses valores como estão, nunca some nem recalcule.'
                : '');
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->spec->permissions['view'])) {
            return $error;
        }

        $tqlService = app(SimpleFieldQlService::class);
        $fields = ($this->spec->tqlFields)();
        $tql = trim((string) $request->string('tql'));
        $query = $this->spec->query();

        $search = trim((string) $request->string('search'));
        $filters = new HttpRequest(['search' => $search, 'tql' => $tql]);

        if (($tqlError = $this->spec->tqlError($tql)) !== null) {
            return $this->json(['error' => "TQL inválido: {$tqlError}", 'tql_fields' => array_keys($fields)]);
        }

        if ($this->spec->filterUsing !== null) {
            ($this->spec->filterUsing)($query, $filters, $fields, $tqlService);
        } else {
            AppliesEntityListFilters::apply(
                $query,
                $filters,
                $fields,
                $tqlService,
                $this->spec->searchUsing === null ? $this->spec->searchColumns : [],
            );

            if ($this->spec->searchUsing !== null && $search !== '') {
                ($this->spec->searchUsing)($query, $search);
            }
        }

        $total = (clone $query)->count();
        $limit = min(50, max(1, $request->integer('limit', 20)));
        $byStatus = $this->countByStatus($query);
        $totals = $this->sumColumns($query);

        if ($this->spec->statusEntity !== null) {
            StatusDefinitionJoin::addLabelSelect($query, $this->spec->statusEntity);
        }

        $rows = $query->orderBy($this->spec->defaultSort)->limit($limit)->get()
            ->map(fn ($record) => $this->spec->summarize($record))
            ->all();

        return $this->json(array_filter([
            'total' => $total,
            'by_status' => $byStatus,
            'totals' => $totals,
            'returned' => count($rows),
            'rows' => $rows,
        ], fn ($value) => $value !== null));
    }

    /**
     * Totais por situação com o nome cadastrado em Status (nunca a chave técnica sozinha).
     *
     * @return list<array{status: string, status_label: string, count: int}>|null
     */
    private function countByStatus(Builder $query): ?array
    {
        if ($this->spec->statusEntity === null) {
            return null;
        }

        $column = $query->getModel()->qualifyColumn('status');
        $aggregate = (clone $query)
            ->reorder()
            ->setEagerLoads([])
            ->select($column)
            ->selectRaw('COUNT(*) AS aggregate_count')
            ->groupBy($column);
        $this->addSumSelects($aggregate);

        return $aggregate->toBase()
            ->get()
            ->map(fn ($row) => array_filter([
                'status' => (string) $row->status,
                'status_label' => (string) StatusDefinitionJoin::labelFor($this->spec->statusEntity, $row->status),
                'count' => (int) $row->aggregate_count,
                'totals' => $this->readSums($row),
            ], fn ($value) => $value !== null))
            ->values()
            ->all();
    }

    /**
     * Somas das colunas de valor sobre todo o recorte filtrado (não só as linhas devolvidas).
     *
     * @return array<string, array{label: string, value: float}>|null
     */
    private function sumColumns(Builder $query): ?array
    {
        if ($this->spec->sumColumns === []) {
            return null;
        }

        $aggregate = (clone $query)->reorder()->setEagerLoads([])->select([]);
        $this->addSumSelects($aggregate);

        return $this->readSums($aggregate->toBase()->first());
    }

    private function addSumSelects(Builder $query): void
    {
        foreach (array_keys($this->spec->sumColumns) as $column) {
            $qualified = $query->getModel()->qualifyColumn($column);
            $query->selectRaw("COALESCE(SUM({$qualified}), 0) AS sum_{$column}");
        }
    }

    /**
     * @return array<string, array{label: string, value: float}>|null
     */
    private function readSums(?object $row): ?array
    {
        if ($this->spec->sumColumns === [] || $row === null) {
            return null;
        }

        $totals = [];

        foreach ($this->spec->sumColumns as $column => $label) {
            $totals[$column] = ['label' => $label, 'value' => round((float) ($row->{"sum_{$column}"} ?? 0), 2)];
        }

        return $totals;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Busca livre (mesmas colunas da busca da tela)'),
            'tql' => $schema->string()->description('Filtro TQL, ex.: active = false AND name ~ "PIX"'),
            'limit' => $schema->integer()->description('Máximo de linhas (padrão 20, até 50)'),
        ];
    }
}
