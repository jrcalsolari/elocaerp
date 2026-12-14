<?php

namespace App\Services\Ai\Usage;

use App\Enums\AiUsageSource;
use App\Models\AiUsageEvent;
use App\Models\Tenant;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Agregações do log de uso de IA (somas em SQL sobre colunas decimais: valores exatos).
 * Nunca toca em ai_usage_payloads: textos só aparecem no detalhe master.
 */
class AiUsageReportService
{
    /** Períodos aceitos pelos painéis. */
    public const PERIODS = ['today', '7d', '30d', 'month', 'last_month', '90d'];

    /**
     * Totais do mês corrente da empresa: base do limite mensal e da futura franquia de tokens.
     *
     * @return array{total_tokens: int, cost_usd: string, cost_brl: string, calls: int}
     */
    public function tenantMonthTotals(string $tenantId): array
    {
        return $this->totals(
            AiUsageEvent::query()
                ->where('tenant_id', $tenantId)
                ->where('created_at', '>=', now()->startOfMonth()),
        );
    }

    public function withinConstrutorLimit(string $tenantId): bool
    {
        $limit = (int) config('construtor.limits.max_tokens_per_month', 500000);

        if ($limit <= 0) {
            return true;
        }

        $used = (int) AiUsageEvent::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('source', [AiUsageSource::Construtor->value, AiUsageSource::ConstrutorStudio->value])
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('total_tokens');

        return $used < $limit;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(string $period): array
    {
        $now = CarbonImmutable::now();

        return match ($period) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            'month' => [$now->startOfMonth(), $now->endOfDay()],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            '90d' => [$now->subDays(89)->startOfDay(), $now->endOfDay()],
            default => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
        };
    }

    /**
     * Painel completo para a Plataforma (todas as empresas) ou para uma empresa.
     *
     * @param  array{period?: string|null, tenant_id?: string|null, source?: string|null, model?: string|null, user_id?: string|null, status?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function dashboard(array $filters): array
    {
        $period = in_array($filters['period'] ?? null, self::PERIODS, true) ? $filters['period'] : '30d';
        [$from, $to] = $this->range($period);
        $base = fn (): Builder => $this->filtered($filters)->whereBetween('created_at', [$from, $to]);

        $length = $from->diffInDays($to) + 1;
        $previous = $this->totals($this->filtered($filters)->whereBetween('created_at', [$from->subDays($length), $from->subSecond()]));

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => $this->totals($base()),
            'previous' => $previous,
            'daily' => $this->daily($base(), $from, $to),
            'by_source' => $this->grouped($base(), 'source'),
            'by_model' => $this->grouped($base(), 'model'),
            'by_screen' => $this->grouped($base(), 'screen_key', 10),
            'by_user' => $this->byUser($base()),
            'by_tenant' => empty($filters['tenant_id']) ? $this->byTenant($base()) : [],
            'pricing_missing' => $base()->where('pricing_missing', true)
                ->select('provider', 'model', DB::raw('COUNT(*) as calls'))
                ->groupBy('provider', 'model')
                ->get()
                ->map(fn ($row) => ['provider' => $row->provider, 'model' => $row->model, 'calls' => (int) $row->calls])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AiUsageEvent>
     */
    public function filtered(array $filters): Builder
    {
        return AiUsageEvent::query()
            ->when($filters['tenant_id'] ?? null, fn (Builder $query, string $tenant) => $query->where('tenant_id', $tenant))
            ->when($filters['source'] ?? null, fn (Builder $query, string $source) => $query->where('source', $source))
            ->when($filters['model'] ?? null, fn (Builder $query, string $model) => $query->where('model', $model))
            ->when($filters['user_id'] ?? null, fn (Builder $query, string $user) => $query->where('user_id', $user))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status));
    }

    /**
     * @param  Builder<AiUsageEvent>  $query
     * @return array{total_tokens: int, input_tokens: int, cached_input_tokens: int, output_tokens: int, cost_usd: string, cost_brl: string, calls: int, errors: int}
     */
    public function totals(Builder $query): array
    {
        $row = $query->toBase()->selectRaw(implode(', ', [
            'COUNT(*) as calls',
            'COALESCE(SUM(total_tokens), 0) as total_tokens',
            'COALESCE(SUM(input_tokens), 0) as input_tokens',
            'COALESCE(SUM(cached_input_tokens), 0) as cached_input_tokens',
            'COALESCE(SUM(output_tokens), 0) as output_tokens',
            'COALESCE(SUM(cost_usd), 0) as cost_usd',
            'COALESCE(SUM(cost_brl), 0) as cost_brl',
            "COALESCE(SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END), 0) as errors",
        ]))->first();

        return [
            'calls' => (int) ($row->calls ?? 0),
            'total_tokens' => (int) ($row->total_tokens ?? 0),
            'input_tokens' => (int) ($row->input_tokens ?? 0),
            'cached_input_tokens' => (int) ($row->cached_input_tokens ?? 0),
            'output_tokens' => (int) ($row->output_tokens ?? 0),
            'cost_usd' => $this->decimal($row->cost_usd ?? 0, 8),
            'cost_brl' => $this->decimal($row->cost_brl ?? 0, 6),
            'errors' => (int) ($row->errors ?? 0),
        ];
    }

    /**
     * @param  Builder<AiUsageEvent>  $query
     * @return list<array{date: string, total_tokens: int, cost_usd: string, cost_brl: string, calls: int}>
     */
    private function daily(Builder $query, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $query->toBase()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as calls, COALESCE(SUM(total_tokens), 0) as total_tokens, COALESCE(SUM(cost_usd), 0) as cost_usd, COALESCE(SUM(cost_brl), 0) as cost_brl')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->get()
            ->keyBy(fn ($row) => (string) $row->day);

        $series = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $series[] = [
                'date' => $day->toDateString(),
                'calls' => (int) ($row->calls ?? 0),
                'total_tokens' => (int) ($row->total_tokens ?? 0),
                'cost_usd' => $this->decimal($row->cost_usd ?? 0, 8),
                'cost_brl' => $this->decimal($row->cost_brl ?? 0, 6),
            ];
        }

        return $series;
    }

    /**
     * @param  Builder<AiUsageEvent>  $query
     * @return list<array{key: string|null, label: string, calls: int, total_tokens: int, cost_usd: string, cost_brl: string}>
     */
    private function grouped(Builder $query, string $column, int $limit = 20): array
    {
        return $query->toBase()
            ->selectRaw("{$column} as group_key, COUNT(*) as calls, COALESCE(SUM(total_tokens), 0) as total_tokens, COALESCE(SUM(cost_usd), 0) as cost_usd, COALESCE(SUM(cost_brl), 0) as cost_brl")
            ->groupBy($column)
            ->orderByDesc('cost_usd')
            ->orderByDesc('total_tokens')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'key' => $row->group_key,
                'label' => $this->labelFor($column, $row->group_key),
                'calls' => (int) $row->calls,
                'total_tokens' => (int) $row->total_tokens,
                'cost_usd' => $this->decimal($row->cost_usd, 8),
                'cost_brl' => $this->decimal($row->cost_brl, 6),
            ])
            ->all();
    }

    /**
     * @param  Builder<AiUsageEvent>  $query
     * @return list<array<string, mixed>>
     */
    private function byUser(Builder $query): array
    {
        $rows = $this->grouped($query, 'user_id', 10);
        $names = User::query()->whereIn('id', array_filter(array_column($rows, 'key')))->pluck('name', 'id');

        return array_map(fn (array $row) => [...$row, 'label' => $row['key'] ? ($names[$row['key']] ?? 'Usuário removido') : 'Sistema / automação'], $rows);
    }

    /**
     * @param  Builder<AiUsageEvent>  $query
     * @return list<array<string, mixed>>
     */
    private function byTenant(Builder $query): array
    {
        $rows = $this->grouped($query, 'tenant_id', 15);
        $names = Tenant::query()->whereIn('id', array_filter(array_column($rows, 'key')))->get()
            ->mapWithKeys(fn (Tenant $tenant) => [$tenant->id => $tenant->name ?? $tenant->id]);

        return array_map(fn (array $row) => [...$row, 'label' => $row['key'] ? ($names[$row['key']] ?? $row['key']).' · '.$row['key'] : 'Plataforma (sem empresa)'], $rows);
    }

    private function labelFor(string $column, mixed $key): string
    {
        if ($key === null || $key === '') {
            return $column === 'source' ? 'Não identificado' : '—';
        }

        return $column === 'source'
            ? (AiUsageSource::tryFrom((string) $key)?->label() ?? (string) $key)
            : (string) $key;
    }

    private function decimal(mixed $value, int $scale): string
    {
        return (string) BigDecimal::of((string) ($value ?: '0'))->toScale($scale, RoundingMode::HalfUp);
    }
}
