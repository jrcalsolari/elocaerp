<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\CapabilityScope;

class MoneyFinderCapability extends BaseCapability
{
    public function key(): string
    {
        return 'money_finder';
    }

    public function label(): string
    {
        return 'Encontrar dinheiro';
    }

    public function icon(): string
    {
        return 'sack-dollar';
    }

    public function description(): string
    {
        return 'Encontre receitas a recuperar, economias e oportunidades financeiras.';
    }

    public function interaction(): string
    {
        return self::INTERACTION_INSTANT;
    }

    public function priority(CapabilityScope $scope): int
    {
        return match ($scope->domain) {
            CapabilityScope::DOMAIN_FINANCIAL => 95,
            CapabilityScope::DOMAIN_COMMERCIAL => 80,
            default => 60,
        };
    }

    public function allowedBlocks(): array
    {
        return ['money_panel', 'finding_card', 'analysis_coverage'];
    }

    public function instructions(CapabilityScope $scope, array $input): string
    {
        return <<<PROMPT
FERRAMENTA: "Encontrar dinheiro" — oportunidades de recuperar receita, reduzir desperdício e melhorar resultado.

Passos:
1. Chame RunCapabilityProbesTool.
2. Considere SOMENTE verificações com amount e amount_class. Cada uma vira no máximo um item do money_panel com seu probe_ref
   (o sistema preenche valor e classe; você escreve title, explanation curta, recovery high|medium|low e action prática).
3. Nunca some classes diferentes no texto e nunca trate estimativa ou oportunidade comercial como dinheiro recuperado.
   Classes: confirmed (valor devido e vencido), recoverable (receita usada e não cobrada), saving (economia possível),
   estimate (estimativa com premissas), commercial_opportunity (potencial de venda).
4. Achados sem valor monetário relevantes podem virar finding_card (máx. 3).
5. Inclua analysis_coverage. Se nenhuma verificação tiver valor, não envie money_panel: diga que não encontrou oportunidades financeiras nas verificações feitas.

{$this->sharedRules($scope)}
PROMPT;
    }
}
