<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\CapabilityAvailability;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\History\GetRecordTimelineTool;
use App\Ai\Capabilities\History\RecordTimelineBuilder;
use App\Models\User;

/**
 * "Explicar histórico": transforma o histórico técnico do registro aberto em uma narrativa com linha do tempo.
 */
class ExplainHistoryCapability extends BaseCapability
{
    private const SUPPORTED_RECORDS = ['commercial_document', 'financial_title', 'partner', 'product', 'asset', 'fiscal_document', 'billing_cycle', 'field_visit', 'bank_slip'];

    public function key(): string
    {
        return 'explain_history';
    }

    public function label(): string
    {
        return 'Explicar histórico';
    }

    public function icon(): string
    {
        return 'clock-rotate-left';
    }

    public function description(): string
    {
        return 'Entenda o que aconteceu com este registro ao longo do tempo.';
    }

    public function interaction(): string
    {
        return self::INTERACTION_INSTANT;
    }

    public function priority(CapabilityScope $scope): int
    {
        return $scope->hasRecord() ? 80 : 0;
    }

    public function availability(User $user, CapabilityScope $scope): CapabilityAvailability
    {
        if (! $scope->hasRecord() || ! in_array($scope->record['entity_type'], self::SUPPORTED_RECORDS, true)) {
            return CapabilityAvailability::unavailable('Abra um registro (documento, título, parceiro, produto, equipamento, nota fiscal, ciclo de faturamento, visita ou boleto) para ver o histórico dele.');
        }

        return CapabilityAvailability::available();
    }

    public function allowedBlocks(): array
    {
        return ['timeline', 'finding_card'];
    }

    public function tools(User $user, CapabilityScope $scope, array $input): array
    {
        return [new GetRecordTimelineTool($scope, app(RecordTimelineBuilder::class))];
    }

    public function instructions(CapabilityScope $scope, array $input): string
    {
        return <<<PROMPT
FERRAMENTA: "Explicar histórico" — conte o que aconteceu com o registro aberto ao longo do tempo.

Passos:
1. Chame GetRecordTimelineTool. Os eventos (data, responsável, valor anterior → novo, justificativa) vêm daqui.
2. Chame PresentCopilotResultTool com UM bloco timeline:
   {"type":"timeline","title":"opcional","narrative":"3–6 frases contando a história em ordem: início, mudanças relevantes, situação atual",
    "highlights":[{"event_id":"id exato de um evento","why":"por que importa (consequência)"}]}
   O sistema anexa a lista completa de eventos. Destaque só o que importa (mudança de preço/desconto/datas, estorno, cancelamento,
   atraso, manutenção, rejeição fiscal) — no máximo 6. Não repita evento por evento na narrativa.
3. Se o histórico revelar um problema concreto (ex.: desconto concedido depois de faturado, baixa estornada sem nova baixa), um finding_card opcional.
4. Sua resposta em texto: UMA frase curta convidando a ver a linha do tempo. Não repita a narrativa (ela já aparece no bloco).

Regras:
- Se o log de alterações não cobre o período antigo, diga que o histórico detalhado de campos só existe a partir de quando passou a ser registrado.
- Não atribua intenção ou causa sem justificativa registrada; diferencie fato de hipótese.

{$this->sharedRules($scope)}
PROMPT;
    }
}
