<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Support\Automation\AgentTriggerConfigNormalizer;
use App\Support\Automation\AutomationTriggerEventCatalog;

/**
 * Traduz o pedido da GIA para o gatilho e o cargo que o ERP realmente grava.
 */
final class AutomationStudioPayload
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{error: string}|array{config: array<string, mixed>}
     */
    public static function trigger(array $input): array
    {
        $events = self::events($input['events'] ?? []);
        if (isset($events['error'])) {
            return $events;
        }

        $dailyAt = self::clock($input['daily_at'] ?? null);
        if (isset($dailyAt['error'])) {
            return $dailyAt;
        }

        $weeklyTime = self::clock($input['weekly_time'] ?? null);
        if (isset($weeklyTime['error'])) {
            return $weeklyTime;
        }

        $poll = self::poll($input['poll_minutes'] ?? null);
        if (isset($poll['error'])) {
            return $poll;
        }

        $weekly = self::weekly(
            is_array($input['weekly_days'] ?? null) ? $input['weekly_days'] : [],
            $weeklyTime['value'],
        );
        if (isset($weekly['error'])) {
            return $weekly;
        }

        $cron = trim((string) ($input['cron'] ?? ''));
        $mode = $cron !== '' ? 'cron' : 'simple';

        if ($events['values'] === [] && $dailyAt['value'] === null && $poll['value'] === null && $weekly['value'] === null && $cron === '') {
            return ['error' => 'Informe um horário (daily_at), uma varredura (poll_minutes), um evento, uma agenda semanal ou um cron.'];
        }

        $config = AgentTriggerConfigNormalizer::normalize([
            'events' => $events['values'],
            'daily_at' => $dailyAt['value'],
            'interval_minutes' => $poll['value'],
            'schedule' => [
                'mode' => $mode,
                'poll_minutes' => $poll['value'],
                'daily_times' => $dailyAt['value'] !== null ? [$dailyAt['value']] : [],
                'weekly' => $weekly['value'],
                'hourly_minute' => null,
                'cron' => $cron !== '' ? $cron : null,
            ],
        ]);

        if ($mode === 'cron' && ($config['schedule']['cron'] ?? null) === null) {
            return ['error' => 'Expressão cron inválida. Use 5 campos, por exemplo 0 8 * * 1-5.'];
        }

        return ['config' => $config];
    }

    /**
     * Campos de gatilho aceitos pelas tools do estúdio.
     */
    public const TRIGGER_FIELDS = ['daily_at', 'poll_minutes', 'events', 'weekly_days', 'weekly_time', 'cron'];

    /**
     * @param  array<string, mixed>  $input
     */
    public static function hasTrigger(array $input): bool
    {
        foreach (self::TRIGGER_FIELDS as $field) {
            $value = $input[$field] ?? null;

            if ($value !== null && $value !== '' && $value !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gatilho em linguagem de usuário, para o cartão de confirmação.
     *
     * @param  array<string, mixed>  $input
     */
    public static function describeTrigger(array $input): string
    {
        $parts = [];
        $labels = AutomationTriggerEventCatalog::labels();

        if (filled($input['daily_at'] ?? null)) {
            $parts[] = 'Todo dia às '.trim((string) $input['daily_at']);
        }

        if (filled($input['poll_minutes'] ?? null)) {
            $parts[] = 'A cada '.(int) $input['poll_minutes'].' minuto(s)';
        }

        if (is_array($input['weekly_days'] ?? null) && $input['weekly_days'] !== []) {
            $names = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];
            $days = array_map(static fn (mixed $day): string => $names[(int) $day] ?? (string) $day, $input['weekly_days']);
            $parts[] = 'Toda '.implode(', ', $days).' às '.trim((string) ($input['weekly_time'] ?? ''));
        }

        foreach (is_array($input['events'] ?? null) ? $input['events'] : [] as $event) {
            $parts[] = 'Quando: '.($labels[(string) $event] ?? (string) $event);
        }

        if (filled($input['cron'] ?? null)) {
            $parts[] = 'Agenda cron '.trim((string) $input['cron']);
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }

    /**
     * Linhas do cartão de confirmação das tools do estúdio de automações.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<array{label: string, value: string, source: string}>
     */
    public static function previewRows(string $tool, array $arguments): array
    {
        $rows = [];
        $add = static function (string $label, mixed $value) use (&$rows): void {
            if ($value !== null && $value !== '') {
                $rows[] = ['label' => $label, 'value' => (string) $value, 'source' => 'IA'];
            }
        };

        if ($tool === 'CreateAutomationAgentTool') {
            $autonomy = AgentAutonomy::tryFrom(trim((string) ($arguments['autonomy'] ?? '')));
            $add('Cargo', $arguments['name'] ?? null);
            $add('Missão', $arguments['instructions'] ?? null);
            $add('Autonomia', $autonomy?->label());

            if (self::hasTrigger($arguments)) {
                $add('Fluxo', $arguments['flow_name'] ?? $arguments['name'] ?? null);
                $add('Gatilho', self::describeTrigger($arguments));
                $add('Situação', ($arguments['enabled'] ?? false) ? 'Ligado' : 'Desligado (ligue quando quiser)');
            }

            return $rows;
        }

        $agent = filled($arguments['agent_id'] ?? null) ? Agent::query()->find($arguments['agent_id']) : null;
        $add('Fluxo', $arguments['name'] ?? null);
        $add('Cargo', $agent?->name);

        if (self::hasTrigger($arguments)) {
            $add('Gatilho', self::describeTrigger($arguments));
        }

        if (array_key_exists('enabled', $arguments)) {
            $add('Situação', $arguments['enabled'] ? 'Ligado' : 'Desligado');
        }

        return $rows;
    }

    /**
     * Fluxo padrão: gatilho → condição livre → cargo.
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    public static function flowGraph(string $agentId): array
    {
        return [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho', 'position' => ['x' => 200, 'y' => 48]],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Condição', 'position' => ['x' => 200, 'y' => 200], 'filter' => []],
                [
                    'id' => 'agent-1',
                    'type' => 'agent',
                    'label' => 'Executar agente',
                    'position' => ['x' => 200, 'y' => 352],
                    'agent_id' => $agentId,
                ],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ],
        ];
    }

    public static function autonomy(mixed $value): AgentAutonomy|string
    {
        $autonomy = AgentAutonomy::tryFrom(trim((string) $value));

        if ($autonomy === null) {
            return 'Autonomia inválida. Use observe (só apontar), fix (corrigir o que faltou) ou full_work (fazer o trabalho inteiro).';
        }

        return $autonomy;
    }

    public static function agent(string $agentId): Agent|string
    {
        $agent = Agent::query()->find($agentId);

        if (! $agent instanceof Agent) {
            return 'Cargo não encontrado. Consulte ListAutomationStudioTool e use o id retornado.';
        }

        return $agent;
    }

    /**
     * @return array{error: string}|array{values: list<string>}
     */
    private static function events(mixed $events): array
    {
        if (! is_array($events)) {
            return ['error' => 'events precisa ser uma lista de chaves.'];
        }

        $valid = AutomationTriggerEventCatalog::validKeys();
        $values = [];

        foreach ($events as $event) {
            $key = trim((string) $event);
            if ($key === '') {
                continue;
            }

            if (! in_array($key, $valid, true)) {
                return ['error' => "Evento desconhecido: {$key}. Use uma chave do catálogo, por exemplo commercial.sale.created ou ticket.created."];
            }

            $values[] = $key;
        }

        return ['values' => array_values(array_unique($values))];
    }

    /**
     * @return array{error: string}|array{value: ?string}
     */
    private static function clock(mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['value' => null];
        }

        $time = trim((string) $value);
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return ['error' => "Horário inválido: {$time}. Use HH:MM, por exemplo 06:30."];
        }

        return ['value' => $time];
    }

    /**
     * @return array{error: string}|array{value: ?int}
     */
    private static function poll(mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['value' => null];
        }

        $minutes = (int) $value;
        if ($minutes < 1 || $minutes > 1440) {
            return ['error' => 'poll_minutes precisa ficar entre 1 e 1440.'];
        }

        return ['value' => $minutes];
    }

    /**
     * @param  list<mixed>  $days
     * @return array{error: string}|array{value: ?array{days: list<int>, time: string}}
     */
    private static function weekly(array $days, ?string $time): array
    {
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn (mixed $day): int => (int) $day,
            $days,
        ), static fn (int $day): bool => $day >= 1 && $day <= 7)));

        if ($normalized === [] && $time === null) {
            return ['value' => null];
        }

        if ($normalized === [] || $time === null) {
            return ['error' => 'Agenda semanal precisa de weekly_days (1=segunda … 7=domingo) e weekly_time.'];
        }

        sort($normalized);

        return ['value' => ['days' => $normalized, 'time' => $time]];
    }
}
