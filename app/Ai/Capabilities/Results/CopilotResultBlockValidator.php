<?php

namespace App\Ai\Capabilities\Results;

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\Audit\AuditCorrections;
use App\Ai\Capabilities\Integration\AgentProposal;
use App\Ai\Capabilities\InteractiveTools\InteractiveToolSpec;
use App\Ai\Capabilities\InteractiveTools\InvalidInteractiveToolSpec;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Simulations\SimulationCatalog;
use App\Support\Expressions\SafeExpressionException;
use Illuminate\Support\Str;

/**
 * Valida os blocos estruturados emitidos pelo modelo antes de chegarem ao navegador.
 *
 * - Só tipos permitidos pela capacidade; campos conhecidos, texto puro e tamanhos limitados.
 * - Registros citados são revalidados (existem no tenant e o usuário pode vê-los).
 * - Valores do painel de dinheiro vêm dos probes, não do modelo; totais por classe calculados aqui.
 * - Simuladores são montados pelo catálogo determinístico; o modelo só comenta.
 */
class CopilotResultBlockValidator
{
    public const BLOCK_TYPES = [
        'finding_card',
        'kpi_group',
        'evidence_list',
        'comparison_table',
        'chart',
        'hypothesis_list',
        'money_panel',
        'simulator',
        'analysis_coverage',
        'audit_report',
        'timeline',
        'recommendation_card',
        'agent_proposal',
        'interactive_tool',
    ];

    public const FINDING_CATEGORIES = [
        'financial_risk',
        'operational_risk',
        'inconsistency',
        'incomplete_process',
        'commercial_opportunity',
        'financial_loss',
        'dependency',
        'anomaly',
    ];

    public const SEVERITIES = ['critical', 'high', 'medium', 'low', 'info'];

    private const VALUE_FORMATS = ['currency', 'number', 'percent'];

    public function __construct(
        private readonly RecordReferenceResolver $references,
        private readonly SimulationCatalog $simulations,
        private readonly AuditCheckRegistry $audit,
        private readonly InteractiveToolSpec $interactiveTools,
    ) {}

    /**
     * @param  list<mixed>  $blocks
     * @return array{blocks: list<array<string, mixed>>, errors: list<string>}
     */
    public function validate(array $blocks, ResultBlockContext $context): array
    {
        $accepted = [];
        $errors = [];

        foreach (array_slice($blocks, 0, 12) as $index => $block) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            $position = $index + 1;

            if (! is_string($type) || ! in_array($type, self::BLOCK_TYPES, true)) {
                $errors[] = "Bloco {$position}: tipo desconhecido.";

                continue;
            }

            if (! in_array($type, $context->allowedBlocks, true)) {
                $errors[] = "Bloco {$position}: tipo {$type} não é permitido nesta ferramenta.";

                continue;
            }

            try {
                $normalized = match ($type) {
                    'finding_card' => $this->findingCard($block, $context),
                    'kpi_group' => $this->kpiGroup($block),
                    'evidence_list' => $this->evidenceList($block, $context),
                    'comparison_table' => $this->comparisonTable($block),
                    'chart' => $this->chart($block),
                    'hypothesis_list' => $this->hypothesisList($block, $context),
                    'money_panel' => $this->moneyPanel($block, $context),
                    'simulator' => $this->simulator($block, $context),
                    'analysis_coverage' => $this->analysisCoverage($block, $context),
                    'audit_report' => $this->auditReport($block, $context),
                    'timeline' => $this->timeline($block, $context),
                    'recommendation_card' => $this->recommendationCard($block, $context),
                    'agent_proposal' => $this->agentProposal($block),
                    'interactive_tool' => $this->interactiveTool($block, $context),
                };
            } catch (InvalidResultBlock $exception) {
                $errors[] = "Bloco {$position} ({$type}): {$exception->getMessage()}";

                continue;
            }

            $accepted[] = ['type' => $type, ...$normalized];
        }

        return ['blocks' => $accepted, 'errors' => $errors];
    }

    /**
     * @return array<string, mixed>
     */
    private function findingCard(array $block, ResultBlockContext $context): array
    {
        $probeRef = $this->text($block['probe_ref'] ?? null, 80);

        if ($probeRef !== null && ! $this->probeExists($probeRef, $context)) {
            throw new InvalidResultBlock('probe_ref não corresponde a nenhuma verificação executada.');
        }

        return array_filter([
            'title' => $this->requiredText($block, 'title', 160),
            'category' => $this->enum($block['category'] ?? null, self::FINDING_CATEGORIES, 'category'),
            'severity' => $this->enum($block['severity'] ?? null, self::SEVERITIES, 'severity'),
            'explanation' => $this->requiredText($block, 'explanation', 800),
            'impact' => $this->text($block['impact'] ?? null, 400),
            'evidence' => $this->textList($block['evidence'] ?? [], 8, 300),
            'records' => $this->records($block['records'] ?? [], $context),
            'recommendation' => $this->text($block['recommendation'] ?? null, 400),
            'action' => $this->text($block['action'] ?? null, 160),
            'probe_ref' => $probeRef,
            'recurrence_candidate' => (bool) ($block['recurrence_candidate'] ?? false),
            'correction' => $probeRef !== null ? $this->audit->correctionFor($probeRef, $context->user) : null,
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * @return array<string, mixed>
     */
    private function kpiGroup(array $block): array
    {
        $items = [];

        foreach (array_slice($this->list($block['items'] ?? []), 0, 8) as $item) {
            if (! is_array($item) || ! is_numeric($item['value'] ?? null)) {
                continue;
            }

            $items[] = array_filter([
                'label' => $this->requiredText($item, 'label', 80),
                'value' => round((float) $item['value'], 4),
                'format' => in_array($item['format'] ?? null, self::VALUE_FORMATS, true) ? $item['format'] : 'number',
                'hint' => $this->text($item['hint'] ?? null, 160),
            ], fn ($value) => $value !== null);
        }

        if ($items === []) {
            throw new InvalidResultBlock('sem indicadores numéricos válidos.');
        }

        return array_filter(['title' => $this->text($block['title'] ?? null, 120), 'items' => $items], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function evidenceList(array $block, ResultBlockContext $context): array
    {
        $items = [];

        foreach (array_slice($this->list($block['items'] ?? []), 0, 12) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $items[] = array_filter([
                'text' => $this->requiredText($item, 'text', 300),
                'kind' => in_array($item['kind'] ?? null, ['fact', 'data', 'event'], true) ? $item['kind'] : 'fact',
                'records' => $this->records($item['records'] ?? [], $context),
            ], fn ($value) => $value !== null && $value !== []);
        }

        if ($items === []) {
            throw new InvalidResultBlock('sem evidências.');
        }

        return array_filter(['title' => $this->text($block['title'] ?? null, 120), 'items' => $items], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function comparisonTable(array $block): array
    {
        $columns = $this->textList($block['columns'] ?? [], 6, 60);

        if ($columns === []) {
            throw new InvalidResultBlock('sem colunas.');
        }

        $rows = [];

        foreach (array_slice($this->list($block['rows'] ?? []), 0, 12) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $values = array_map(
                fn ($value) => is_numeric($value) ? round((float) $value, 4) : (string) ($this->text($value, 120) ?? '—'),
                array_slice($this->list($row['values'] ?? []), 0, count($columns)),
            );

            $rows[] = ['label' => $this->requiredText($row, 'label', 80), 'values' => array_pad($values, count($columns), '—')];
        }

        if ($rows === []) {
            throw new InvalidResultBlock('sem linhas.');
        }

        return array_filter([
            'title' => $this->text($block['title'] ?? null, 120),
            'format' => in_array($block['format'] ?? null, self::VALUE_FORMATS, true) ? $block['format'] : 'number',
            'columns' => $columns,
            'rows' => $rows,
        ], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function chart(array $block): array
    {
        $categories = $this->textList($block['categories'] ?? [], 24, 40);
        $series = [];

        foreach (array_slice($this->list($block['series'] ?? []), 0, 4) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data = array_map(
                fn ($value) => is_numeric($value) ? round((float) $value, 4) : null,
                array_slice($this->list($item['data'] ?? []), 0, max(1, count($categories))),
            );

            if ($data !== [] && count(array_filter($data, fn ($value) => $value !== null)) > 0) {
                $series[] = ['name' => $this->requiredText($item, 'name', 60), 'data' => $data];
            }
        }

        if ($categories === [] || $series === []) {
            throw new InvalidResultBlock('gráfico sem categorias ou séries numéricas.');
        }

        [$categories, $series] = $this->chronological($categories, $series);

        return array_filter([
            'title' => $this->text($block['title'] ?? null, 120),
            'chart_type' => in_array($block['chart_type'] ?? null, ['line', 'column', 'bar'], true) ? $block['chart_type'] : 'column',
            'format' => ($block['format'] ?? null) === 'currency' ? 'currency' : 'number',
            'categories' => $categories,
            'series' => $series,
        ], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function hypothesisList(array $block, ResultBlockContext $context): array
    {
        $items = [];

        foreach (array_slice($this->list($block['items'] ?? []), 0, 8) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $items[] = array_filter([
                'statement' => $this->requiredText($item, 'statement', 300),
                'status' => $this->enum($item['status'] ?? null, ['proven', 'hypothesis', 'discarded', 'insufficient'], 'status'),
                'evidence' => $this->textList($item['evidence'] ?? [], 6, 300),
                'records' => $this->records($item['records'] ?? [], $context),
            ], fn ($value) => $value !== null && $value !== []);
        }

        if ($items === []) {
            throw new InvalidResultBlock('sem hipóteses.');
        }

        return array_filter(['title' => $this->text($block['title'] ?? null, 120), 'items' => $items], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function moneyPanel(array $block, ResultBlockContext $context): array
    {
        $amounts = ProbeRegistry::amountsByRef($context->probeRun());
        $items = [];
        $seen = [];

        foreach (array_slice($this->list($block['items'] ?? []), 0, 12) as $item) {
            $probeRef = is_array($item) ? ($item['probe_ref'] ?? null) : null;

            // Sem probe correspondente não há valor comprovado — o item é descartado (nunca inventado).
            if (! is_string($probeRef) || ! isset($amounts[$probeRef]) || isset($seen[$probeRef])) {
                continue;
            }

            $seen[$probeRef] = true;
            $records = $this->probeRecords($probeRef, $context);

            $items[] = array_filter([
                'probe_ref' => $probeRef,
                'title' => $this->requiredText($item, 'title', 160),
                'explanation' => $this->text($item['explanation'] ?? null, 500),
                'amount' => $amounts[$probeRef]['amount'],
                'amount_class' => $amounts[$probeRef]['amount_class'],
                'recovery' => in_array($item['recovery'] ?? null, ['high', 'medium', 'low'], true) ? $item['recovery'] : null,
                'action' => $this->text($item['action'] ?? null, 200),
                'records' => $records,
                'assumptions' => $this->probeAssumptions($probeRef, $context),
                'correction' => $this->audit->correctionFor($probeRef, $context->user),
            ], fn ($value) => $value !== null && $value !== []);
        }

        if ($items === []) {
            throw new InvalidResultBlock('nenhum item com probe_ref de uma verificação que encontrou valor.');
        }

        $totals = [];

        foreach (ProbeResult::AMOUNT_CLASSES as $class) {
            $sum = array_sum(array_column(array_filter($items, fn ($item) => $item['amount_class'] === $class), 'amount'));

            if ($sum > 0) {
                $totals[$class] = round($sum, 2);
            }
        }

        return ['items' => $items, 'totals_by_class' => $totals];
    }

    /**
     * @return array<string, mixed>
     */
    private function simulator(array $block, ResultBlockContext $context): array
    {
        $key = is_string($block['simulation_key'] ?? null) ? $block['simulation_key'] : '';
        $simulation = $this->simulations->find($context->user, $context->scope, $key);

        if ($simulation === null) {
            throw new InvalidResultBlock('simulação indisponível neste contexto.');
        }

        try {
            $spec = $simulation->build($context->scope);
        } catch (SafeExpressionException $exception) {
            report($exception);
            $spec = null;
        }

        if ($spec === null) {
            throw new InvalidResultBlock('faltam dados reais para montar esta simulação.');
        }

        $built = $spec->toBlock();
        unset($built['type']);

        return array_filter([
            ...$built,
            'records' => $this->records($spec->records, $context),
            'assumptions' => $this->textList($block['assumptions'] ?? [], 6, 300),
            'risks' => $this->textList($block['risks'] ?? [], 6, 300),
            'alternatives' => $this->textList($block['alternatives'] ?? [], 6, 300),
            'recommendation' => $this->text($block['recommendation'] ?? null, 600),
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Ferramenta criada pelo copiloto: definição declarativa validada aqui e consultas rodadas com as permissões do usuário.
     *
     * @return array<string, mixed>
     */
    private function interactiveTool(array $block, ResultBlockContext $context): array
    {
        $spec = is_array($block['spec'] ?? null) ? $block['spec'] : $block;

        try {
            $normalized = $this->interactiveTools->normalize($spec);
        } catch (InvalidInteractiveToolSpec $exception) {
            throw new InvalidResultBlock($exception->getMessage());
        }

        return ['spec' => $normalized, ...$this->interactiveTools->render($normalized, $context->user)];
    }

    /**
     * Proposta de agente da Central: mesmo contrato do Estúdio e classificação corrigida para não prometer demais.
     *
     * @return array<string, mixed>
     */
    private function agentProposal(array $block): array
    {
        $proposal = AgentProposal::normalize($block);

        if (is_string($proposal)) {
            throw new InvalidResultBlock($proposal);
        }

        return $proposal;
    }

    /**
     * @return array<string, mixed>
     */
    private function analysisCoverage(array $block, ResultBlockContext $context): array
    {
        $run = $context->probeRun();

        $checked = array_map(fn (array $result) => [
            'label' => (string) $result['label'],
            'status' => ($result['status'] ?? 'ok') === 'attention' ? 'attention' : 'ok',
        ], $run['checked']);
        $known = array_column($checked, 'label');

        // Itens extras citados pelo modelo entram como "verificado", sem poder mudar o status real dos probes.
        foreach ($this->textList($block['checked'] ?? [], 10, 160) as $label) {
            if (! in_array($label, $known, true)) {
                $checked[] = ['label' => $label, 'status' => 'ok'];
                $known[] = $label;
            }
        }

        return array_filter([
            'checked' => $checked,
            'not_checked' => array_values(array_unique([
                ...array_map(fn (string $label) => "{$label} (sem permissão)", $run['skipped_without_permission']),
                ...array_map(fn (string $label) => "{$label} (falhou)", $run['failed']),
                ...$this->textList($block['not_checked'] ?? [], 10, 160),
            ])),
            'note' => $this->text($block['note'] ?? null, 400),
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Relatório de auditoria montado a partir da execução real das verificações; o modelo só acrescenta notas.
     *
     * @return array<string, mixed>
     */
    private function auditReport(array $block, ResultBlockContext $context): array
    {
        $run = $context->auditRun();

        if ($run['checks'] === []) {
            throw new InvalidResultBlock('nenhuma verificação de auditoria foi executada.');
        }

        $notes = [];

        foreach (array_slice($this->list($block['notes'] ?? []), 0, 20) as $note) {
            if (is_array($note) && is_string($note['check_ref'] ?? null)) {
                $notes[$note['check_ref']] = array_filter([
                    'explanation' => $this->text($note['explanation'] ?? null, 500),
                    'impact' => $this->text($note['impact'] ?? null, 300),
                    'recommendation' => $this->text($note['recommendation'] ?? null, 300),
                ], fn ($value) => $value !== null);
            }
        }

        $severityOrder = array_flip(['critical', 'high', 'medium', 'low']);
        $checks = array_map(function (array $check) use ($notes, $context) {
            $failed = $check['status'] === 'failed';
            $correction = $failed && isset($check['correction']['tool']) && AuditCorrections::allowed($context->user, $check['correction']['tool'])
                ? ['check_key' => $check['check_ref'], 'label' => (string) $check['correction']['label']]
                : null;

            return array_filter([
                'check_ref' => $check['check_ref'],
                'label' => $check['label'],
                'status' => $check['status'],
                'summary' => $check['summary'],
                'severity' => $check['severity'] ?? null,
                'count' => $check['count'] ?? null,
                'records' => $failed ? $this->records($check['records'] ?? [], $context) : null,
                'correction' => $correction,
                ...($failed ? ($notes[$check['check_ref']] ?? []) : []),
            ], fn ($value) => $value !== null && $value !== []);
        }, $run['checks']);

        usort($checks, fn (array $left, array $right) => [($left['status'] === 'failed' ? 0 : 1), $severityOrder[$left['severity'] ?? 'low'] ?? 9]
            <=> [($right['status'] === 'failed' ? 0 : 1), $severityOrder[$right['severity'] ?? 'low'] ?? 9]);

        $failedCount = count(array_filter($checks, fn ($check) => $check['status'] === 'failed'));

        return array_filter([
            'summary' => $this->text($block['summary'] ?? null, 400),
            'counts' => ['total' => count($checks), 'passed' => count($checks) - $failedCount, 'failed' => $failedCount],
            'checks' => $checks,
            'not_checked' => array_values(array_unique([
                ...array_map(fn (string $label) => "{$label} (sem permissão)", $run['skipped_without_permission']),
                ...array_map(fn (string $label) => "{$label} (falhou)", $run['failed_to_run']),
            ])),
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Linha do tempo real do registro aberto; o modelo escreve a narrativa e só pode destacar eventos existentes.
     *
     * @return array<string, mixed>
     */
    private function timeline(array $block, ResultBlockContext $context): array
    {
        $timeline = $context->timeline();

        if ($timeline === null || $timeline['events'] === []) {
            throw new InvalidResultBlock('não há histórico disponível para o registro aberto.');
        }

        $eventIds = array_column($timeline['events'], 'id');
        $highlights = [];

        foreach (array_slice($this->list($block['highlights'] ?? []), 0, 12) as $highlight) {
            if (is_array($highlight) && is_string($highlight['event_id'] ?? null) && in_array($highlight['event_id'], $eventIds, true)) {
                $highlights[$highlight['event_id']] = $this->text($highlight['why'] ?? null, 300) ?? '';
            }
        }

        $references = [];

        foreach ($timeline['events'] as $event) {
            foreach ($event['records'] ?? [] as $record) {
                $references[] = $record;
            }
        }

        $resolved = [];

        foreach ($this->references->resolveMany($references, $context->user) as $record) {
            $resolved[$record['entity_type'].':'.$record['id']] = $record;
        }

        $events = array_map(function (array $event) use ($highlights, $resolved) {
            $records = array_values(array_filter(array_map(
                fn (array $record) => $resolved[$record['entity_type'].':'.$record['id']] ?? null,
                $event['records'] ?? [],
            )));

            return array_filter([
                ...$event,
                'records' => $records,
                'highlight' => array_key_exists($event['id'], $highlights) ? true : null,
                'why' => ($highlights[$event['id']] ?? '') !== '' ? $highlights[$event['id']] : null,
            ], fn ($value) => $value !== null && $value !== []);
        }, $timeline['events']);

        return array_filter([
            'title' => $this->text($block['title'] ?? null, 120) ?? "Histórico — {$timeline['title']}",
            'narrative' => $this->text($block['narrative'] ?? null, 1500),
            'events' => $events,
            'omitted' => $timeline['omitted'] ?: null,
            'sources' => $timeline['sources'],
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Recomendação só é aceita com evidência real: probe executado ou registro resolvido.
     *
     * @return array<string, mixed>
     */
    private function recommendationCard(array $block, ResultBlockContext $context): array
    {
        $probeRefs = array_values(array_filter(
            $this->textList($block['probe_refs'] ?? [], 6, 80),
            fn (string $ref) => $this->probeExists($ref, $context),
        ));
        $records = $this->records($block['records'] ?? [], $context);

        if ($probeRefs === [] && $records === []) {
            throw new InvalidResultBlock('recomendação sem evidência (probe_refs ou records válidos).');
        }

        return array_filter([
            'title' => $this->requiredText($block, 'title', 160),
            'what' => $this->requiredText($block, 'what', 400),
            'why' => $this->requiredText($block, 'why', 600),
            'benefit' => $this->text($block['benefit'] ?? null, 300),
            'evidence' => $this->textList($block['evidence'] ?? [], 6, 300),
            'risks' => $this->textList($block['risks'] ?? [], 5, 300),
            'alternatives' => $this->textList($block['alternatives'] ?? [], 4, 300),
            'priority' => in_array($block['priority'] ?? null, ['high', 'medium', 'low'], true) ? $block['priority'] : null,
            'probe_refs' => $probeRefs,
            'records' => $records,
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Categorias que são períodos (YYYY, YYYY-MM ou YYYY-MM-DD) ficam em ordem cronológica crescente.
     *
     * @param  list<string>  $categories
     * @param  list<array{name: string, data: list<float|null>}>  $series
     * @return array{0: list<string>, 1: list<array{name: string, data: list<float|null>}>}
     */
    private function chronological(array $categories, array $series): array
    {
        foreach ($categories as $category) {
            if (! preg_match('/^\d{4}(-\d{2}){0,2}$/', $category)) {
                return [$categories, $series];
            }
        }

        $order = array_keys($categories);
        usort($order, fn (int $left, int $right) => strcmp($categories[$left], $categories[$right]));

        return [
            array_map(fn (int $index) => $categories[$index], $order),
            array_map(fn (array $item) => [
                ...$item,
                'data' => array_map(fn (int $index) => $item['data'][$index] ?? null, $order),
            ], $series),
        ];
    }

    private function probeExists(string $probeRef, ResultBlockContext $context): bool
    {
        return in_array($probeRef, array_column($context->probeRun()['checked'], 'probe_ref'), true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function probeRecords(string $probeRef, ResultBlockContext $context): array
    {
        foreach ($context->probeRun()['checked'] as $result) {
            if ($result['probe_ref'] === $probeRef) {
                return $this->records($result['records'] ?? [], $context);
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function probeAssumptions(string $probeRef, ResultBlockContext $context): array
    {
        foreach ($context->probeRun()['checked'] as $result) {
            if ($result['probe_ref'] === $probeRef) {
                return array_values($result['assumptions'] ?? []);
            }
        }

        return [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function records(mixed $records, ResultBlockContext $context): array
    {
        return $this->references->resolveMany(array_slice($this->list($records), 0, 10), $context->user);
    }

    private function requiredText(array $source, string $key, int $max): string
    {
        $value = $this->text($source[$key] ?? null, $max);

        if ($value === null) {
            throw new InvalidResultBlock("campo {$key} obrigatório.");
        }

        return $value;
    }

    /**
     * Texto puro: sem HTML/markdown estrutural, espaços normalizados e tamanho limitado.
     */
    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
        $clean = trim((string) preg_replace('/(^#+\s*)|(\*\*|__|`)/u', '', $clean));

        return $clean === '' ? null : Str::limit($clean, $max, '…');
    }

    /**
     * @return list<string>
     */
    private function textList(mixed $values, int $maxItems, int $maxLength): array
    {
        return array_values(array_filter(array_map(
            fn ($value) => $this->text($value, $maxLength),
            array_slice($this->list($values), 0, $maxItems),
        )));
    }

    /**
     * @param  list<string>  $allowed
     */
    private function enum(mixed $value, array $allowed, string $field): string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw new InvalidResultBlock("{$field} inválido (use: ".implode(', ', $allowed).').');
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
