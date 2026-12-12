<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\Audit\AuditCorrections;
use App\Ai\Capabilities\Audit\RunAuditChecksTool;
use App\Ai\Capabilities\CapabilityAvailability;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Support\AiAssistantContext;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * "Auditar": verificações determinísticas de integridade + correções preparadas sob aprovação.
 * Remove as tools de escrita do especialista e expõe só as correções catalogadas.
 */
class AuditCapability extends BaseCapability
{
    public function __construct(private readonly AuditCheckRegistry $checks) {}

    public function key(): string
    {
        return 'audit';
    }

    public function label(): string
    {
        return 'Auditar';
    }

    public function icon(): string
    {
        return 'shield-halved';
    }

    public function description(): string
    {
        return 'Verifique a integridade das informações e dos processos.';
    }

    public function interaction(): string
    {
        return self::INTERACTION_INSTANT;
    }

    public function priority(CapabilityScope $scope): int
    {
        return match ($scope->domain) {
            CapabilityScope::DOMAIN_FINANCIAL, CapabilityScope::DOMAIN_FISCAL => 85,
            default => 65,
        };
    }

    public function availability(User $user, CapabilityScope $scope): CapabilityAvailability
    {
        if ($this->checks->applicable($scope) === []) {
            return CapabilityAvailability::unavailable('Ainda não há verificações de auditoria para esta tela.');
        }

        return CapabilityAvailability::available();
    }

    public function inputRules(): array
    {
        return ['check_key' => ['nullable', 'string', 'max:80', Rule::in(array_map(fn ($check) => $check->key(), $this->checks->all()))]];
    }

    public function userMessage(array $input): string
    {
        $check = isset($input['check_key']) ? $this->checks->find((string) $input['check_key']) : null;

        return $check ? "Preparar correção: {$check->label()}" : $this->label();
    }

    public function allowedBlocks(): array
    {
        return ['audit_report', 'finding_card'];
    }

    public function tools(User $user, CapabilityScope $scope, array $input): array
    {
        $context = AiAssistantContext::fromArray(['route' => $scope->route, 'record' => $scope->record]);

        return [
            new RunAuditChecksTool($scope, $this->checks, $input['check_key'] ?? null),
            ...AuditCorrections::tools($user, $context, $this->checks->correctionToolsFor($scope)),
        ];
    }

    public function instructions(CapabilityScope $scope, array $input): string
    {
        $focus = isset($input['check_key'])
            ? "FOCO: o usuário pediu para preparar a correção da verificação \"{$input['check_key']}\". Rode só ela, escolha o(s) registro(s) e chame a tool de correção indicada em correction.tool para propor a ação. O cartão de aprovação aparece para o usuário; nada é executado sem confirmação. Corrija um registro por vez."
            : 'Auditoria completa do contexto: não proponha correções agora; elas são preparadas quando o usuário pedir ("Preparar correção").';

        return <<<PROMPT
FERRAMENTA: "Auditar" — auditoria pontual do contexto atual com regras determinísticas.

{$focus}

Passos:
1. Chame RunAuditChecksTool. Aprovado/reprovado, gravidade e registros vêm da regra — não altere.
2. Chame PresentCopilotResultTool com UM bloco audit_report:
   {"type":"audit_report","summary":"1–2 frases","notes":[{"check_ref":"…","explanation":"por que importa","impact":"efeito concreto","recommendation":"correção sugerida"}]}
   O sistema monta a lista de verificações (realizadas, aprovadas e reprovadas) a partir da execução real; você só escreve notas para as reprovadas.
3. Responda em 1–2 frases com a prioridade principal.

Regras inegociáveis:
- Não altere registros por conta própria. Correções só pelas tools de correção, que sempre pedem confirmação na interface.
- Não invente inconsistências: se tudo passou, diga isso e cite o que foi verificado.
- Nunca diga "tudo em conformidade" se alguma verificação foi reprovada ou pulada por falta de permissão (cite as puladas).
- Textos curtos em português do Brasil, sem markdown nos blocos.

Contexto resolvido da tela:
{$scope->describe()}
PROMPT;
    }
}
