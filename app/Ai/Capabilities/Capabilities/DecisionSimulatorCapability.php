<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\CapabilityAvailability;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Contracts\ProvidesCapabilityOptions;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationCatalog;
use App\Models\User;
use Illuminate\Validation\Rule;

class DecisionSimulatorCapability extends BaseCapability implements ProvidesCapabilityOptions
{
    public function __construct(private readonly SimulationCatalog $simulations) {}

    public function key(): string
    {
        return 'decision_simulator';
    }

    public function label(): string
    {
        return 'Simular decisão';
    }

    public function icon(): string
    {
        return 'calculator';
    }

    public function description(): string
    {
        return 'Entenda as consequências de uma decisão antes de executá-la.';
    }

    public function interaction(): string
    {
        return self::INTERACTION_GUIDED;
    }

    public function priority(CapabilityScope $scope): int
    {
        return $scope->hasRecord() ? 95 : 70;
    }

    public function availability(User $user, CapabilityScope $scope): CapabilityAvailability
    {
        if ($this->simulations->applicable($user, $scope) === []) {
            return CapabilityAvailability::unavailable($scope->hasRecord()
                ? 'Nenhuma simulação se aplica a este registro (ex.: documento cancelado ou concluído).'
                : 'Abra um registro (documento, título, parceiro ou produto) para simular decisões sobre ele.');
        }

        return CapabilityAvailability::available();
    }

    public function inputRules(): array
    {
        return ['simulation_key' => ['required', 'string', Rule::in(SimulationCatalog::keys())]];
    }

    public function userMessage(array $input): string
    {
        $label = SimulationCatalog::labelFor((string) ($input['simulation_key'] ?? ''));

        return 'Simular decisão'.($label ? ": {$label}" : '');
    }

    public function options(User $user, CapabilityScope $scope): array
    {
        return [
            'simulations' => array_map(fn (DecisionSimulation $simulation) => [
                'key' => $simulation->key(),
                'label' => $simulation->label(),
                'description' => $simulation->description(),
            ], $this->simulations->applicable($user, $scope)),
        ];
    }

    public function allowedBlocks(): array
    {
        return ['simulator', 'finding_card'];
    }

    public function instructions(CapabilityScope $scope, array $input): string
    {
        $key = (string) ($input['simulation_key'] ?? '');

        return <<<PROMPT
FERRAMENTA: "Simular decisão" — simulação "{$key}" sobre dados reais, sem alterar nada.

O sistema monta o simulador (valores-base reais, controles e fórmulas determinísticas). Você NÃO calcula valores.
Passos:
1. Se ajudar a apontar riscos, chame RunCapabilityProbesTool (ex.: cliente inadimplente, margem baixa).
2. Chame PresentCopilotResultTool com UM bloco simulator: simulation_key "{$key}", assumptions (premissas a observar),
   risks (riscos concretos desta decisão), alternatives (2–3 alternativas) e recommendation (sua orientação).
   Opcionalmente um finding_card se um probe revelar risco relevante.
3. Responda em 1–2 frases convidando o usuário a mexer nos controles.

{$this->sharedRules($scope)}
PROMPT;
    }
}
