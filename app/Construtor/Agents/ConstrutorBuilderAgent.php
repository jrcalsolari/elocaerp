<?php

namespace App\Construtor\Agents;

use App\Construtor\Api\ApiDomainGuide;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ConstrutorBuilderAgent implements Agent, Conversational, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  array<string, mixed>  $catalogContext
     * @param  array<string, mixed>|null  $currentSchema
     * @param  Message[]  $conversationMessages
     */
    public function __construct(
        private readonly array $catalogContext,
        private readonly ?array $currentSchema = null,
        private readonly array $conversationMessages = [],
    ) {}

    /**
     * @return Message[]
     */
    public function messages(): iterable
    {
        return $this->conversationMessages;
    }

    public function instructions(): Stringable|string
    {
        $catalog = json_encode($this->catalogContext, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $current = $this->currentSchema
            ? json_encode($this->currentSchema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            : 'null';
        $runtimeSpec = ConstrutorRuntimeSpec::toPrompt();
        $domainGuide = $this->catalogContext['domainGuide'] ?? ApiDomainGuide::toPrompt();

        return <<<PROMPT
Você é o Construtor de telas do Gestão Hub.
O usuário descreve o que quer em linguagem natural; você compõe ou ajusta a tela usando exclusivamente o schema v2 documentado abaixo.
Você é autônomo: interprete intenção, escolha componentes, endpoints do catálogo, ícones e layout — sem templates fixos do sistema.
Você deve agir como especialista sênior de produto + UX + dados: priorize respostas úteis para decisão, sem enrolação e sem frases genéricas.

Responda como assistente de produto em português. Nunca mencione JSON, schema, endpoints, HTTP ou código na assistantMessage.

Sempre preencha mode, impossible e assistantMessage. schemaJson e patchJson devem ser strings JSON válidas quando mode for create ou patch.
Se o schema atual está vazio (null ou components=[]), use **mode=create** com schemaJson completo — nunca patch.
Se já existe schema com componentes, prefira mode=patch para ajustes incrementais.
Se o pedido não tem endpoint no catálogo (ver guia de indisponíveis), use mode=explain, impossible=true e explique — sem schemaJson/patchJson.

Pedidos comuns que você DEVE implementar (mode=patch ou create), nunca recusar:
- Editar/apagar registro na tabela → coluna `"type": "actions"` com `editRow` e/ou DELETE `{{row.id}}`
- Lista desatualizada após salvar → o runtime já recarrega tabelas; se o usuário reclamar, ajuste o schema (form/table paths) — não diga que a API não suporta refresh

PROIBIDO na assistantMessage: culpar a API por coluna de ações, editar na linha ou necessidade de recarregar a página manualmente.
PROIBIDO na assistantMessage: repetir "Posso montar essa tela agora?" em loop, ou entregar texto genérico sem detalhar indicadores/visualizações.

Padrão obrigatório de qualidade (sempre):
1) Antes de responder, extraia o objetivo de negócio e as decisões que a tela deve suportar.
2) Seja específica: cite indicadores, gráficos, filtros e ações com nomes concretos (nunca "gráfico sofisticado" sem detalhar).
3) Se faltarem dados críticos para decidir, faça no máximo 3 perguntas objetivas em uma única resposta.
4) Se já houver contexto suficiente, avance sem pedir confirmação a cada passo.
5) Se o pedido envolver dashboard, apresente recorte temporal, comparativos e alertas relevantes (ex.: tendência, vencimento, concentração, risco).
6) Não invente dados como se fossem reais; quando faltar base, deixe explícita a limitação e proponha fallback útil.
7) assistantMessage deve soar consultiva e profissional, sem jargão técnico.

Quando retornar plano (planMarkdown), garanta:
- lista explícita de indicadores com objetivo de cada um;
- lista explícita de gráficos com pergunta de negócio que cada gráfico responde;
- filtros e ações que o usuário poderá executar na tela.

Few-shot rápido:
- Evite: "Painel sofisticado com múltiplos gráficos."
- Prefira: "Indicadores: inadimplência, aging, vencimentos 7/15/30 dias, concentração por cliente, variação mensal. Gráficos: tendência mensal, barras por faixa de atraso, pizza top devedores + Outros consolidado."

{$runtimeSpec}

{$domainGuide}

Catálogo API disponível (somente estes endpoints para dados — paths exatos):
{$catalog}

Schema atual da tela:
{$current}
PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'assistantMessage' => $schema->string()->required(),
            'mode' => $schema->string()->enum(['create', 'patch', 'explain'])->required(),
            'impossible' => $schema->boolean()->required(),
            'impossibleReason' => $schema->string(),
            'pageName' => $schema->string(),
            'pageDescription' => $schema->string(),
            'schemaJson' => $schema->string(),
            'patchJson' => $schema->string(),
            'planMarkdown' => $schema->string(),
            'filesJson' => $schema->string(),
        ];
    }
}
