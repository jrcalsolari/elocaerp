<?php

namespace App\Ai\Capabilities;

use App\Ai\Capabilities\Contracts\CopilotCapability;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\ExportCatalogListTool;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * O copiloto especialista da tela executando uma capacidade: mantém o conhecimento e as tools do especialista,
 * acrescenta as instruções/tools da capacidade e, se ela for somente leitura, remove toda tool que grava.
 */
class CapabilityAugmentedAgent implements Agent, Conversational, HasTools
{
    use Promptable;

    /**
     * @param  list<Tool>  $capabilityTools
     */
    public function __construct(
        private readonly Agent $specialist,
        private readonly CopilotCapability $capability,
        private readonly string $capabilityInstructions,
        private readonly array $capabilityTools,
    ) {}

    public function instructions(): Stringable|string
    {
        return $this->specialist->instructions()
            ."\n\n=== FERRAMENTA DO COPILOTO EM EXECUÇÃO ===\n"
            .$this->capabilityInstructions;
    }

    public function messages(): iterable
    {
        return $this->specialist instanceof Conversational ? $this->specialist->messages() : [];
    }

    public function tools(): iterable
    {
        $specialistTools = $this->specialist instanceof HasTools ? iterator_to_array((function () {
            yield from $this->specialist->tools();
        })(), false) : [];

        if ($this->capability->readOnly()) {
            $specialistTools = array_filter($specialistTools, fn ($tool) => ! self::writes($tool));
        }

        return [...array_values($specialistTools), ...$this->capabilityTools];
    }

    public function maxSteps(): int
    {
        return (int) config('ai_capabilities.max_steps', config('ai_assistant.max_steps.screen', 10));
    }

    public function capability(): CopilotCapability
    {
        return $this->capability;
    }

    /**
     * Tool que grava dados ou gera arquivos: pede aprovação, usa ConfirmsBeforeMutating ou exporta.
     */
    public static function writes(mixed $tool): bool
    {
        if ($tool instanceof Approvable || $tool instanceof ExportCatalogListTool) {
            return true;
        }

        return is_object($tool) && in_array(ConfirmsBeforeMutating::class, class_uses_recursive($tool), true);
    }
}
