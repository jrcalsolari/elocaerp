<?php

namespace App\Support\Http;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
     * @return list<array{key: string, label: string, color: string, terminal: bool}>
     */
    public static function statusesFor(EntityType|string $entityType): array
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return StatusDefinition::query()
            ->where('entity_type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (StatusDefinition $status) => $status->show_in_listing ?? true)
            ->map(fn (StatusDefinition $status) => self::normalizeStatus([
                'key' => $status->key,
                'label' => $status->label,
                'color' => $status->color,
                'terminal' => (bool) $status->blocks_editing,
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
        $columns = [];
        $more = $request->input('kanban_more', []);
        $more = is_array($more) ? $more : [];

        foreach ($statuses as $status) {
            $definition = self::normalizeStatus($status);
            $key = $definition['key'];
            $columnQuery = (clone $query)->where($qualifiedStatus, $key);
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
     * @return array{key: string, label: string, color: string, terminal: bool}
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
