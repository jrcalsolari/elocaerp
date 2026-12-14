<?php

namespace App\Support\Http;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusCatalogRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class KanbanListBuilder
{
    public const VIEW_TABLE = 'table';

    public const VIEW_KANBAN = 'kanban';

    public const DEFAULT_PER_COLUMN = 20;

    public const MAX_PER_COLUMN = 100;

    /**
     * @var list<string>
     */
    private const TERMINAL_KEYS = [
        'cancelled',
        'closed',
        'completed',
        'reversed',
        'rejected',
        'sold',
    ];

    public static function view(Request $request): string
    {
        return $request->input('view') === self::VIEW_KANBAN
            ? self::VIEW_KANBAN
            : self::VIEW_TABLE;
    }

    public static function isKanban(Request $request): bool
    {
        return self::view($request) === self::VIEW_KANBAN;
    }

    /**
     * @return list<array{key: string, label: string, color: string, terminal: bool, situation_id: string|null, entity_type: string|null, icon: string|null}>
     */
    public static function statusesFor(EntityType|string $entityType): array
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        $resolver = app(StatusBehaviorResolver::class);

        return app(StatusCatalogRepository::class)->forEntity($type)
            ->filter(fn (StatusDefinition $status) => $resolver->showInListing($type, $status->key)
                && $status->behaviorValue('show_in_kanban') !== false)
            ->map(fn (StatusDefinition $status) => self::normalizeStatus([
                'id' => (string) $status->getKey(),
                'entity_type' => $type,
                'key' => $status->key,
                'label' => $status->label,
                'color' => $status->color,
                'icon' => $status->icon,
                'terminal' => (bool) $status->resolvedCategory()?->isTerminal() || $resolver->blocksEditing($type, $status->key),
            ]))
            ->values()
            ->all();
    }

    /**
     * @param  list<array{key?: string, value?: string, id?: string, label?: string, name?: string, color?: ?string, terminal?: bool}>  $statuses
     * @param  array<string, string>  $moneyColumns
     * @return array{columns: list<array{key: string, label: string, color: string, terminal: bool, count: int, sums: array<string, float>, items: list<mixed>, has_more: bool}>}
     */
    public static function make(
        Builder $query,
        Request $request,
        array $statuses,
        string $statusColumn = 'status',
        array $moneyColumns = [],
        int $defaultLimit = self::DEFAULT_PER_COLUMN,
    ): array {
        self::assertSafeIdentifier($statusColumn);

        $model = $query->getModel();
        $table = $model->getTable();
        self::assertSafeIdentifier($table);

        $qualifiedStatus = "{$table}.{$statusColumn}";
        $bySituation = $statusColumn === 'status' && Schema::hasColumn($table, 'status_definition_id');
        $columns = [];
        $more = $request->input('kanban_more', []);
        $more = is_array($more) ? $more : [];

        foreach ($statuses as $status) {
            $definition = self::normalizeStatus($status);
            $key = $definition['key'];
            $columnQuery = $bySituation && $definition['situation_id'] !== null
                ? (clone $query)->where(fn (Builder $situation) => $situation
                    ->where("{$table}.status_definition_id", $definition['situation_id'])
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull("{$table}.status_definition_id")->where($qualifiedStatus, $key)))
                : (clone $query)->where($qualifiedStatus, $key);
            $count = (int) (clone $columnQuery)->reorder()->count();
            $limit = self::resolveColumnLimit($more, $key, $defaultLimit);

            $sums = [];
            foreach ($moneyColumns as $column => $label) {
                self::assertSafeIdentifier($column);
                $sums[$column] = (float) (clone $columnQuery)->reorder()->sum("{$table}.{$column}");
            }

            $items = (clone $columnQuery)->limit($limit)->get();

            $columns[] = [
                'key' => $key,
                'label' => $definition['label'],
                'color' => $definition['color'],
                'terminal' => $definition['terminal'],
                'situation_id' => $definition['situation_id'],
                'entity_type' => $definition['entity_type'],
                'icon' => $definition['icon'],
                'count' => $count,
                'sums' => $sums,
                'items' => $items,
                'has_more' => $count > $items->count(),
            ];
        }

        return ['columns' => $columns];
    }

    /**
     * @param  list<array{key?: string, value?: string, id?: string, label?: string, name?: string, color?: ?string, terminal?: bool}>  $statuses
     * @param  list<string>  $sortable
     * @param  array<string, string>  $moneyColumns
     * @return array{items: LengthAwarePaginator, kanban: ?array, view: string}
     */
    public static function split(
        Request $request,
        Builder $query,
        array $statuses,
        array $sortable,
        string $defaultSort = 'created_at',
        string $defaultDirection = 'desc',
        string $statusColumn = 'status',
        array $moneyColumns = [],
        ?callable $transformItem = null,
    ): array {
        $view = self::view($request);

        if ($view === self::VIEW_KANBAN) {
            ListQuery::applySort($query, $request, $sortable, $defaultSort, $defaultDirection);
            $kanban = self::make($query, $request, $statuses, $statusColumn, $moneyColumns);

            if ($transformItem !== null) {
                foreach ($kanban['columns'] as $index => $column) {
                    $kanban['columns'][$index]['items'] = Collection::make($column['items'])
                        ->map($transformItem)
                        ->values();
                }
            }

            $total = collect($kanban['columns'])->sum('count');

            return [
                'items' => self::emptyPaginator((int) $total),
                'kanban' => $kanban,
                'view' => $view,
            ];
        }

        $items = ListQuery::paginate($query, $request, $sortable, $defaultSort, $defaultDirection);

        if ($transformItem !== null) {
            $items->through($transformItem);
        }

        return [
            'items' => $items,
            'kanban' => null,
            'view' => $view,
        ];
    }

    public static function emptyPaginator(int $total = 0): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], $total, ListQuery::defaultPerPage(), 1);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array{key: string, label: string, color: string, terminal: bool, situation_id: string|null, entity_type: string|null, icon: string|null}
     */
    public static function normalizeStatus(array $status): array
    {
        $key = (string) ($status['key'] ?? $status['value'] ?? $status['id'] ?? '');

        if ($key === '') {
            throw new InvalidArgumentException('Situação do Kanban sem chave.');
        }

        $terminal = array_key_exists('terminal', $status)
            ? (bool) $status['terminal']
            : in_array($key, self::TERMINAL_KEYS, true);

        return [
            'key' => $key,
            'label' => (string) ($status['label'] ?? $status['name'] ?? $key),
            'color' => (string) ($status['color'] ?? 'gray'),
            'terminal' => $terminal,
            'situation_id' => isset($status['situation_id'])
                ? (string) $status['situation_id']
                : (isset($status['id']) && $status['id'] !== $key ? (string) $status['id'] : null),
            'entity_type' => isset($status['entity_type']) ? (string) $status['entity_type'] : null,
            'icon' => isset($status['icon']) ? (string) $status['icon'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $more
     */
    public static function resolveColumnLimit(array $more, string $key, int $defaultLimit = self::DEFAULT_PER_COLUMN): int
    {
        $requested = isset($more[$key]) ? (int) $more[$key] : $defaultLimit;

        return max(1, min(self::MAX_PER_COLUMN, $requested > 0 ? $requested : $defaultLimit));
    }

    private static function assertSafeIdentifier(string $value): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value)) {
            throw new InvalidArgumentException("Identificador inválido para Kanban: {$value}");
        }
    }
}
