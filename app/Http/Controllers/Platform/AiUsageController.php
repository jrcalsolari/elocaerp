<?php

namespace App\Http\Controllers\Platform;

use App\Enums\AiUsageOperation;
use App\Enums\AiUsageSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreAiModelPricingRequest;
use App\Models\AiModelPricing;
use App\Models\AiUsageEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\Usage\AiModelPricingService;
use App\Services\Ai\Usage\AiUsageReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Painel de uso de IA da plataforma (somente master): consumo de todas as empresas, textos e tabela de preços.
 */
class AiUsageController extends Controller
{
    private const FILTER_KEYS = ['period', 'tenant_id', 'source', 'model', 'status', 'user_id'];

    public function index(Request $request, AiUsageReportService $reports): Response
    {
        abort_unless($request->user()?->isMaster(), 403);

        $filters = array_filter($request->only(self::FILTER_KEYS), fn ($value) => is_string($value) && $value !== '');
        $filters['period'] ??= '30d';
        [$from, $to] = $reports->range($filters['period']);

        $events = $reports->filtered($filters)
            ->whereBetween('created_at', [$from, $to])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $userNames = User::query()->whereIn('id', $events->pluck('user_id')->filter())->pluck('name', 'id');
        $tenantNames = $this->tenantNames();
        $parents = AiUsageEvent::query()
            ->whereIn('parent_invocation_id', $events->pluck('invocation_id')->filter())
            ->distinct()
            ->pluck('parent_invocation_id')
            ->flip();

        return Inertia::render('Platform/AiUsage/Index', [
            'filters' => $filters,
            'dashboard' => $reports->dashboard($filters),
            'events' => $events->through(fn (AiUsageEvent $event) => [
                ...$this->serializeEvent($event, $userNames, $tenantNames),
                'has_children' => $event->invocation_id !== null && $parents->has($event->invocation_id),
            ]),
            'options' => [
                'periods' => [
                    ['value' => 'today', 'label' => 'Hoje'],
                    ['value' => '7d', 'label' => 'Últimos 7 dias'],
                    ['value' => '30d', 'label' => 'Últimos 30 dias'],
                    ['value' => 'month', 'label' => 'Mês atual'],
                    ['value' => 'last_month', 'label' => 'Mês anterior'],
                    ['value' => '90d', 'label' => 'Últimos 90 dias'],
                ],
                'sources' => collect(AiUsageSource::cases())->map(fn (AiUsageSource $source) => ['value' => $source->value, 'label' => $source->label()])->all(),
                'operations' => collect(AiUsageOperation::cases())->map(fn (AiUsageOperation $operation) => ['value' => $operation->value, 'label' => $operation->label()])->all(),
                'tenants' => $tenantNames->map(fn (string $name, string $id) => ['value' => $id, 'label' => $name])->values()->all(),
                'models' => AiUsageEvent::query()->distinct()->orderBy('model')->pluck('model')->all(),
                'statuses' => [
                    ['value' => 'ok', 'label' => 'Concluída'],
                    ['value' => 'pending_approval', 'label' => 'Aguardando confirmação'],
                    ['value' => 'error', 'label' => 'Erro'],
                ],
            ],
            'pricings' => AiModelPricing::query()
                ->orderBy('provider')->orderBy('model')->orderBy('min_context_tokens')->orderByDesc('effective_from')
                ->get()
                ->map(fn (AiModelPricing $pricing) => [
                    'id' => $pricing->id,
                    'provider' => $pricing->provider,
                    'model' => $pricing->model,
                    'operation' => $pricing->operation->value,
                    'operation_label' => $pricing->operation->label(),
                    'min_context_tokens' => $pricing->min_context_tokens,
                    'input_per_mtok_usd' => (string) $pricing->input_per_mtok_usd,
                    'cached_input_per_mtok_usd' => $pricing->cached_input_per_mtok_usd !== null ? (string) $pricing->cached_input_per_mtok_usd : null,
                    'cache_write_per_mtok_usd' => $pricing->cache_write_per_mtok_usd !== null ? (string) $pricing->cache_write_per_mtok_usd : null,
                    'output_per_mtok_usd' => (string) $pricing->output_per_mtok_usd,
                    'per_unit_usd' => $pricing->per_unit_usd !== null ? (string) $pricing->per_unit_usd : null,
                    'unit_type' => $pricing->unit_type,
                    'effective_from' => $pricing->effective_from?->toDateString(),
                    'effective_to' => $pricing->effective_to?->toDateString(),
                    'source_url' => $pricing->source_url,
                ])
                ->all(),
            'selectedEvent' => Inertia::optional(fn () => $this->detailFor($request->input('event'))),
        ]);
    }

    /**
     * Detalhe com os textos: carregado por recarga parcial (POST, URL preservada) ao abrir uma chamada.
     */
    public function detail(Request $request): Response
    {
        return $this->index($request, app(AiUsageReportService::class));
    }

    public function storePricing(StoreAiModelPricingRequest $request, AiModelPricingService $pricings): RedirectResponse
    {
        $pricings->createVersion($request->validated());

        return back()->with('success', 'Preço cadastrado. Rode ai-usage:reprice para recalcular chamadas sem preço.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function detailFor(?string $eventId): ?array
    {
        if (! is_string($eventId) || $eventId === '') {
            return null;
        }

        $event = AiUsageEvent::query()->with(['payload', 'pricing'])->find($eventId);

        if ($event === null) {
            return null;
        }

        $userNames = User::query()->whereKey($event->user_id)->pluck('name', 'id');
        $children = AiUsageEvent::query()
            ->where('parent_invocation_id', $event->invocation_id)
            ->orderBy('created_at')
            ->get();

        return [
            ...$this->serializeEvent($event, $userNames, $this->tenantNames()),
            'context' => $event->context,
            'requested_model' => $event->requested_model,
            'cache_write_input_tokens' => $event->cache_write_input_tokens,
            'reasoning_tokens' => $event->reasoning_tokens,
            'usd_brl_rate' => $event->usd_brl_rate !== null ? (string) $event->usd_brl_rate : null,
            'rate_fallback' => $event->rate_fallback,
            'billable_units' => $event->billable_units !== null ? (string) $event->billable_units : null,
            'unit_type' => $event->unit_type,
            'error_class' => $event->error_class,
            'error_message' => $event->error_message,
            'invocation_id' => $event->invocation_id,
            'parent_invocation_id' => $event->parent_invocation_id,
            'pricing' => $event->pricing ? [
                'model' => $event->pricing->model,
                'input_per_mtok_usd' => (string) $event->pricing->input_per_mtok_usd,
                'cached_input_per_mtok_usd' => $event->pricing->cached_input_per_mtok_usd !== null ? (string) $event->pricing->cached_input_per_mtok_usd : null,
                'output_per_mtok_usd' => (string) $event->pricing->output_per_mtok_usd,
                'per_unit_usd' => $event->pricing->per_unit_usd !== null ? (string) $event->pricing->per_unit_usd : null,
                'min_context_tokens' => $event->pricing->min_context_tokens,
                'effective_from' => $event->pricing->effective_from?->toDateString(),
            ] : null,
            'children' => $children->map(fn (AiUsageEvent $child) => [
                'id' => $child->id,
                'agent' => $child->agent,
                'model' => $child->model,
                'total_tokens' => $child->total_tokens,
                'cost_usd' => $child->cost_usd !== null ? (string) $child->cost_usd : null,
            ])->all(),
            'payload' => $event->payload ? [
                'instructions' => $event->payload->instructions,
                'input_text' => $event->payload->input_text,
                'history' => $event->payload->history,
                'output_text' => $event->payload->output_text,
                'tool_calls' => $event->payload->tool_calls,
                'purged_at' => $event->payload->purged_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * @param  Collection<string, string>  $userNames
     * @param  Collection<string, string>  $tenantNames
     * @return array<string, mixed>
     */
    private function serializeEvent(AiUsageEvent $event, $userNames, $tenantNames): array
    {
        return [
            'id' => $event->id,
            'created_at' => $event->created_at?->toIso8601String(),
            'tenant_id' => $event->tenant_id,
            'tenant_name' => $event->tenant_id ? ($tenantNames[$event->tenant_id] ?? $event->tenant_id) : 'Plataforma',
            'user_name' => $event->user_id ? ($userNames[$event->user_id] ?? 'Usuário removido') : 'Sistema',
            'source' => $event->source?->value,
            'source_label' => $event->source?->label() ?? 'Não identificado',
            'operation' => $event->operation?->value,
            'screen_key' => $event->screen_key,
            'route_name' => $event->route_name,
            'agent' => $event->agent,
            'provider' => $event->provider,
            'model' => $event->model,
            'input_tokens' => $event->input_tokens,
            'cached_input_tokens' => $event->cached_input_tokens,
            'output_tokens' => $event->output_tokens,
            'total_tokens' => $event->total_tokens,
            'cost_usd' => $event->cost_usd !== null ? (string) $event->cost_usd : null,
            'cost_brl' => $event->cost_brl !== null ? (string) $event->cost_brl : null,
            'pricing_missing' => $event->pricing_missing,
            'status' => $event->status,
            'steps' => $event->steps,
            'duration_ms' => $event->duration_ms,
        ];
    }

    /**
     * @return Collection<string, string>
     */
    private function tenantNames()
    {
        return Tenant::query()->get()->mapWithKeys(fn (Tenant $tenant) => [(string) $tenant->id => (string) ($tenant->trade_name ?: $tenant->name ?: $tenant->id)]);
    }
}
