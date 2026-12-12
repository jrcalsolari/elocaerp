<?php

namespace App\Ai\Capabilities;

use App\Ai\Capabilities\Capabilities\AuditCapability;
use App\Ai\Capabilities\Capabilities\BlindSpotAnalysisCapability;
use App\Ai\Capabilities\Capabilities\CreateToolCapability;
use App\Ai\Capabilities\Capabilities\DecisionSimulatorCapability;
use App\Ai\Capabilities\Capabilities\DelegateToAgentCapability;
use App\Ai\Capabilities\Capabilities\ExplainHistoryCapability;
use App\Ai\Capabilities\Capabilities\InvestigateCapability;
use App\Ai\Capabilities\Capabilities\MoneyFinderCapability;
use App\Ai\Capabilities\Capabilities\PreventRecurrenceCapability;
use App\Ai\Capabilities\Capabilities\RecommendCapability;
use App\Ai\Capabilities\Contracts\CopilotCapability;
use App\Ai\Capabilities\Contracts\ProvidesCapabilityOptions;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Models\User;

/**
 * Registro central das capacidades da barra de ferramentas do copiloto.
 * Uma definição por capacidade, reaproveitada por todos os copilotos especialistas.
 */
class CopilotCapabilityRegistry
{
    /** @var list<class-string<CopilotCapability>> */
    private const CAPABILITIES = [
        BlindSpotAnalysisCapability::class,
        DecisionSimulatorCapability::class,
        InvestigateCapability::class,
        MoneyFinderCapability::class,
        RecommendCapability::class,
        AuditCapability::class,
        ExplainHistoryCapability::class,
        CreateToolCapability::class,
        DelegateToAgentCapability::class,
        PreventRecurrenceCapability::class,
    ];

    /**
     * Seção de cada ferramenta no menu: análise (padrão), criação, integração com a Central e as contextuais,
     * que só aparecem como botão nos resultados ("Nunca mais deixe isso acontecer").
     *
     * @var array<string, string>
     */
    private const SECTIONS = [
        'create_tool' => 'creation',
        'delegate_to_agent' => 'integration',
        'prevent_recurrence' => 'contextual',
    ];

    public function __construct(private readonly ScreenAgentRegistry $screenAgents) {}

    /**
     * @return list<CopilotCapability>
     */
    public function all(): array
    {
        return array_map(fn (string $class) => app($class), self::CAPABILITIES);
    }

    public function find(string $key): ?CopilotCapability
    {
        foreach ($this->all() as $capability) {
            if ($capability->key() === $key) {
                return $capability;
            }
        }

        return null;
    }

    public function availabilityFor(CopilotCapability $capability, User $user, AiAssistantContext $context): CapabilityAvailability
    {
        if (! $user->can('ai.use')) {
            return CapabilityAvailability::unavailable('Sem permissão para usar a IA.');
        }

        if (! $this->screenAgents->isAvailableForCompany($context->screenAgentKey())) {
            return CapabilityAvailability::unavailable('O assistente desta tela não está disponível para os módulos contratados.');
        }

        return $capability->availability($user, CapabilityScope::fromContext($context));
    }

    /**
     * Ferramentas para o painel: as mais relevantes em destaque, as demais em "Todas as ferramentas".
     * Indisponíveis aparecem com o motivo (nunca como botão que não faz nada).
     *
     * @return array{featured: list<array<string, mixed>>, all: list<array<string, mixed>>, saved_tools: array{enabled: bool, can_create: bool, can_share: bool}}
     */
    public function forPanel(User $user, AiAssistantContext $context): array
    {
        $scope = CapabilityScope::fromContext($context);

        $items = collect($this->all())
            ->map(function (CopilotCapability $capability) use ($user, $context, $scope) {
                $availability = $this->availabilityFor($capability, $user, $context);

                return [
                    'key' => $capability->key(),
                    'label' => $capability->label(),
                    'icon' => $capability->icon(),
                    'description' => $capability->description(),
                    'interaction' => $capability->interaction(),
                    'has_options' => $capability instanceof ProvidesCapabilityOptions,
                    'available' => $availability->available,
                    'unavailable_reason' => $availability->reason,
                    'section' => self::SECTIONS[$capability->key()] ?? 'analysis',
                    'priority' => $availability->available ? $capability->priority($scope) : -1,
                ];
            })
            ->sortByDesc('priority')
            ->values();

        $featuredLimit = (int) config('ai_capabilities.featured_limit', 4);
        $featuredKeys = $items->where('available', true)->where('section', 'analysis')->take($featuredLimit)->pluck('key')->all();
        $strip = fn (array $item) => collect($item)->except('priority')->all();

        return [
            'featured' => $items->filter(fn ($item) => in_array($item['key'], $featuredKeys, true))->map($strip)->values()->all(),
            'all' => $items->map($strip)->all(),
            'saved_tools' => [
                'enabled' => $user->can('ai.use'),
                'can_create' => $user->can('ai.use') && $user->can('ai.tools.create'),
                'can_share' => $user->can('ai.use') && $user->can('ai.tools.share'),
            ],
        ];
    }
}
