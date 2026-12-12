<?php

namespace App\Ai\Capabilities\Results;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Única forma de o copiloto apresentar resultados estruturados (cards, simuladores, painéis).
 * Os blocos são validados e só os aceitos vão para a mensagem; erros voltam ao modelo para correção.
 */
class PresentCopilotResultTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ResultBlockContext $context,
        private readonly CopilotResultBlockValidator $validator,
    ) {}

    /** @var array<string, string> */
    private const FORMATS = [
        'finding_card' => '{"type":"finding_card","title","category"(financial_risk|operational_risk|inconsistency|incomplete_process|commercial_opportunity|financial_loss|dependency|anomaly),"severity"(critical|high|medium|low|info),"explanation","impact","evidence":["…"],"records":[{"entity_type","id"}],"recommendation","action","probe_ref","recurrence_candidate":true|false}',
        'kpi_group' => '{"type":"kpi_group","title","items":[{"label","value":número,"format"(currency|number|percent),"hint"}]}',
        'evidence_list' => '{"type":"evidence_list","title","items":[{"text","kind"(fact|data|event),"records":[…]}]}',
        'comparison_table' => '{"type":"comparison_table","title","format"(currency|number|percent),"columns":["…"],"rows":[{"label","values":[…]}]}',
        'chart' => '{"type":"chart","title","chart_type"(line|column|bar),"format"(currency|number),"categories":["…"],"series":[{"name","data":[números]}]}',
        'hypothesis_list' => '{"type":"hypothesis_list","title","items":[{"statement","status"(proven|hypothesis|discarded|insufficient),"evidence":["…"],"records":[…]}]}',
        'money_panel' => '{"type":"money_panel","items":[{"probe_ref","title","explanation","recovery"(high|medium|low),"action"}]} — valores e classes vêm do probe_ref; item sem probe_ref válido é descartado.',
        'simulator' => '{"type":"simulator","simulation_key","assumptions":["…"],"risks":["…"],"alternatives":["…"],"recommendation"} — controles, valores-base e fórmulas são montados pelo sistema.',
        'analysis_coverage' => '{"type":"analysis_coverage","checked":["…"],"not_checked":["…"],"note"} — o sistema acrescenta as verificações executadas.',
        'audit_report' => '{"type":"audit_report","summary","notes":[{"check_ref","explanation","impact","recommendation"}]} — a lista de verificações vem da execução real.',
        'timeline' => '{"type":"timeline","title","narrative","highlights":[{"event_id","why"}]} — os eventos vêm do histórico real; highlights só com ids existentes.',
        'recommendation_card' => '{"type":"recommendation_card","title","what","why","benefit","evidence":["…"],"risks":["…"],"alternatives":["…"],"priority"(high|medium|low),"probe_refs":["…"],"records":[{"entity_type","id"}]} — exige probe_refs ou records válidos.',
        'agent_proposal' => '{"type":"agent_proposal","mode"(reuse|create),"agent_id"(reuse),"agent"(create):{"name","instructions","autonomy"(observe|fix|full_work),"internet_access"},"flow":{"kind"(once|recurring),"name","trigger"(recurring):{"daily_at"|"events"|"weekly_days"+"weekly_time"|"poll_minutes"|"cron"}},"classification"(monitor|alert|correct_with_approval|prevent),"summary","approval_actions":["…"],"limitations":["…"],"source":{"probe_ref","title"}} — o sistema corrige a classificação se ela prometer mais do que o agente faz.',
        'interactive_tool' => '{"type":"interactive_tool","spec":{"title","description","inputs":[{"key","label","type"(number|currency|percent|slider|select|date),"default","default_from"({dataset}_{alias}),"min","max","step"(percent em escala 0–100),"options":[{"value":número,"label"}]}],"datasets":[{"key","label","query":{JSON do QueryErpDataTool com aggregates e alias; sem select}}],"outputs":[{"key","label","formula","format"(currency|number|percent),"better"(higher|lower)}],"sections":[{"type":"kpis","outputs":["…"]}|{"type":"scenarios","title","input","values":[números],"outputs":["…"]}|{"type":"table","dataset"}|{"type":"chart","dataset","label_column","value_columns":["…"],"chart_type"}|{"type":"cards","items":[{"title","text"}]}],"premises":["…"]}} — fórmulas: + - * / ( ), comparações, min, max, abs, round, pow, if; variáveis = chaves das entradas, {dataset}_{alias} de consultas sem group_by e resultados anteriores.',
    ];

    public function description(): Stringable|string
    {
        $allowed = implode(', ', $this->context->allowedBlocks);
        $formats = collect($this->context->allowedBlocks)
            ->filter(fn (string $type) => isset(self::FORMATS[$type]))
            ->map(fn (string $type) => "- {$type}: ".self::FORMATS[$type])
            ->implode("\n");

        return <<<TEXT
Apresenta o resultado na tela como blocos visuais. Chame UMA vez no fim, com todos os blocos.
Parâmetro blocks = string JSON com uma lista de blocos. Tipos permitidos aqui: {$allowed}.
Formatos (texto puro, sem markdown):
{$formats}
records: só entity_type (commercial_document|financial_title|partner|product|asset|fiscal_document|billing_cycle) + id vindos das tools; o sistema confere permissão e preenche o rótulo.
Retorno: accepted (quantos blocos entraram) e errors (corrija e chame de novo se necessário).
TEXT;
    }

    public function handle(Request $request): Stringable|string
    {
        $raw = $request->all()['blocks'] ?? '[]';
        $blocks = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($blocks)) {
            return $this->json(['accepted' => 0, 'errors' => ['blocks deve ser uma lista JSON válida.']]);
        }

        if (array_is_list($blocks) === false && isset($blocks['type'])) {
            $blocks = [$blocks];
        }

        $result = $this->validator->validate(array_values($blocks), $this->context);

        return $this->json([
            'accepted' => count($result['blocks']),
            'errors' => $result['errors'],
            'result_blocks' => $result['blocks'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'blocks' => $schema->string()->description('Lista JSON de blocos, ex.: [{"type":"finding_card",…}]')->required(),
        ];
    }
}
