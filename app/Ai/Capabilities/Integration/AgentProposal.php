<?php

namespace App\Ai\Capabilities\Integration;

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Support\AutomationStudioPayload;
use App\Enums\AgentAutonomy;
use App\Models\Agent;

/**
 * Proposta de agente da Central montada pelo copiloto (delegar / nunca mais deixe acontecer).
 * Valida contra o mesmo contrato do Estúdio de Automação e corrige a classificação para não prometer
 * mais do que o agente faz: só observar nunca é "corrigir" nem "prevenir"; agenda detecta depois, não impede.
 */
final class AgentProposal
{
    public const MODES = ['reuse', 'create'];

    public const FLOW_KINDS = ['once', 'recurring'];

    public const CLASSIFICATIONS = ['monitor', 'alert', 'correct_with_approval', 'prevent'];

    public const CLASSIFICATION_LABELS = [
        'monitor' => 'Monitora',
        'alert' => 'Alerta',
        'correct_with_approval' => 'Corrige com aprovação',
        'prevent' => 'Previne',
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|string proposta normalizada ou o motivo da recusa
     */
    public static function normalize(array $input): array|string
    {
        $mode = (string) ($input['mode'] ?? '');

        if (! in_array($mode, self::MODES, true)) {
            return 'mode precisa ser reuse (reaproveitar um agente) ou create (criar um novo).';
        }

        $agent = $mode === 'reuse' ? self::existingAgent($input) : self::newAgent($input['agent'] ?? null);

        if (is_string($agent)) {
            return $agent;
        }

        $flow = self::flow($input['flow'] ?? null);

        if (is_string($flow)) {
            return $flow;
        }

        $limitations = self::texts($input['limitations'] ?? [], 6, 240);
        $classification = self::honestClassification(
            (string) ($input['classification'] ?? 'monitor'),
            AgentAutonomy::from($agent['autonomy']),
            $flow,
            $limitations,
        );

        $source = self::source($input['source'] ?? null);

        if ($mode === 'create' && isset($source['probe_ref'])) {
            $agent['instructions'] .= "\n\nRegra de origem: comece chamando RunMonitoringChecksTool com check_refs=[\"{$source['probe_ref']}\"] "
                .'e trabalhe só com os registros, quantidades e valores que ela devolver. Se a verificação vier ok, registre que não há nada a fazer.';
        }

        return [
            'mode' => $mode,
            'summary' => self::text($input['summary'] ?? null, 400) ?? 'Proposta de agente para a Central.',
            'agent' => $agent,
            'flow' => $flow,
            'classification' => $classification,
            'classification_label' => self::CLASSIFICATION_LABELS[$classification],
            'approval_actions' => self::texts($input['approval_actions'] ?? [], 6, 200),
            'limitations' => $limitations,
            'source' => $source,
        ];
    }

    /**
     * Achado de origem; probe_ref só fica se for uma verificação que existe no catálogo.
     *
     * @return array{probe_ref?: string, title?: string}
     */
    private static function source(mixed $source): array
    {
        if (! is_array($source)) {
            return [];
        }

        $probeRef = self::text($source['probe_ref'] ?? null, 80);
        $known = $probeRef !== null
            && (app(ProbeRegistry::class)->find($probeRef) !== null || app(AuditCheckRegistry::class)->find($probeRef) !== null);

        return array_filter([
            'probe_ref' => $known ? $probeRef : null,
            'title' => self::text($source['title'] ?? null, 160),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|string
     */
    private static function existingAgent(array $input): array|string
    {
        $agentId = trim((string) ($input['agent_id'] ?? ($input['agent']['id'] ?? '')));
        $agent = $agentId !== '' ? Agent::query()->find($agentId) : null;

        if (! $agent instanceof Agent) {
            return 'Para reaproveitar, informe o agent_id de um agente que já existe na Central (FindCompatibleAgentsTool).';
        }

        $autonomy = $agent->autonomy instanceof AgentAutonomy ? $agent->autonomy : AgentAutonomy::tryFrom((string) $agent->autonomy) ?? AgentAutonomy::Observe;

        return [
            'id' => (string) $agent->id,
            'name' => (string) $agent->name,
            'instructions' => null,
            'autonomy' => $autonomy->value,
            'autonomy_label' => $autonomy->label(),
            'internet_access' => (bool) $agent->internet_access,
            'enabled' => (bool) $agent->enabled,
        ];
    }

    /**
     * @return array<string, mixed>|string
     */
    private static function newAgent(mixed $agent): array|string
    {
        if (! is_array($agent)) {
            return 'Para criar, informe agent com name, instructions e autonomy.';
        }

        $name = self::text($agent['name'] ?? null, 120);
        $instructions = self::text($agent['instructions'] ?? null, 4000);

        if ($name === null || mb_strlen($name) < 3) {
            return 'O nome do agente precisa ter pelo menos 3 caracteres.';
        }

        if ($instructions === null || mb_strlen($instructions) < 40) {
            return 'As instruções do agente precisam descrever a missão com pelo menos 40 caracteres.';
        }

        $autonomy = AutomationStudioPayload::autonomy($agent['autonomy'] ?? '');

        if (is_string($autonomy)) {
            return $autonomy;
        }

        return [
            'id' => null,
            'name' => $name,
            'instructions' => $instructions,
            'autonomy' => $autonomy->value,
            'autonomy_label' => $autonomy->label(),
            'internet_access' => (bool) ($agent['internet_access'] ?? false),
            'enabled' => false,
        ];
    }

    /**
     * @return array<string, mixed>|string
     */
    private static function flow(mixed $flow): array|string
    {
        if (! is_array($flow)) {
            return 'Informe flow com kind (once para uma execução agora, recurring para recorrente) e nome.';
        }

        $kind = (string) ($flow['kind'] ?? '');

        if (! in_array($kind, self::FLOW_KINDS, true)) {
            return 'flow.kind precisa ser once ou recurring.';
        }

        $name = self::text($flow['name'] ?? null, 120);

        if ($name === null || mb_strlen($name) < 3) {
            return 'O nome do fluxo precisa ter pelo menos 3 caracteres.';
        }

        if ($kind === 'once') {
            return ['kind' => 'once', 'name' => $name, 'trigger' => [], 'trigger_config' => [], 'events' => []];
        }

        $trigger = is_array($flow['trigger'] ?? null) ? $flow['trigger'] : [];
        $validated = AutomationStudioPayload::trigger($trigger);

        if (isset($validated['error'])) {
            return $validated['error'];
        }

        return [
            'kind' => 'recurring',
            'name' => $name,
            'trigger' => array_filter($trigger, fn ($value) => $value !== null && $value !== '' && $value !== []),
            'trigger_config' => $validated['config'],
            'events' => array_values($validated['config']['events'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $flow
     * @param  list<string>  $limitations
     */
    private static function honestClassification(string $requested, AgentAutonomy $autonomy, array $flow, array &$limitations): string
    {
        $classification = in_array($requested, self::CLASSIFICATIONS, true) ? $requested : 'monitor';

        if ($autonomy === AgentAutonomy::Observe && in_array($classification, ['correct_with_approval', 'prevent'], true)) {
            $limitations[] = 'O agente só observa e avisa: ele não corrige nem impede o problema.';

            return 'alert';
        }

        if ($classification === 'prevent' && $flow['events'] === []) {
            $limitations[] = $flow['kind'] === 'once'
                ? 'Execução única: trata o que já existe, não impede casos futuros.'
                : 'Roda por agenda: detecta depois que o problema aparece, não impede na hora em que acontece.';

            return 'correct_with_approval';
        }

        return $classification;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim(strip_tags((string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $values, int $limit, int $max): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($value) => self::text($value, $max), array_slice($values, 0, $limit))));
    }
}
