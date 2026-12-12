<?php

declare(strict_types=1);

namespace App\Ai\Tools\AutomationStudio;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Agent;
use App\Models\AgentAutomation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListAutomationStudioTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista cargos (agentes) e fluxos já existentes, com id, autonomia, se está ligado e o gatilho gravado. '
            .'Consulte antes de criar para não duplicar.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('automation.agents.view')) {
            return $error;
        }

        $agents = Agent::query()
            ->orderBy('name')
            ->limit(60)
            ->get(['id', 'name', 'catalog_key', 'autonomy', 'enabled']);

        $flows = AgentAutomation::query()
            ->with('agent:id,name')
            ->orderBy('name')
            ->limit(60)
            ->get();

        return $this->json([
            'agents' => $agents->map(fn (Agent $agent): array => [
                'id' => $agent->id,
                'name' => $agent->name,
                'catalog' => $agent->catalog_key !== null,
                'autonomy' => $agent->autonomy?->value,
                'enabled' => (bool) $agent->enabled,
            ])->all(),
            'flows' => $flows->map(fn (AgentAutomation $flow): array => [
                'id' => $flow->id,
                'name' => $flow->name,
                'agent_id' => $flow->agent_id,
                'agent_name' => $flow->agent?->name,
                'enabled' => (bool) $flow->enabled,
                'trigger' => $this->triggerSummary(is_array($flow->trigger_config) ? $flow->trigger_config : []),
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function triggerSummary(array $config): string
    {
        $parts = [];
        $events = is_array($config['events'] ?? null) ? $config['events'] : [];
        if ($events !== []) {
            $parts[] = 'eventos: '.implode(', ', array_map('strval', $events));
        }

        $schedule = is_array($config['schedule'] ?? null) ? $config['schedule'] : [];
        $times = is_array($schedule['daily_times'] ?? null) ? $schedule['daily_times'] : [];
        if ($times !== []) {
            $parts[] = 'todo dia às '.implode(', ', array_map('strval', $times));
        } elseif (filled($config['daily_at'] ?? null)) {
            $parts[] = 'todo dia às '.$config['daily_at'];
        }

        $poll = $schedule['poll_minutes'] ?? $config['interval_minutes'] ?? null;
        if (is_numeric($poll) && (int) $poll > 0) {
            $parts[] = 'varredura a cada '.(int) $poll.' min';
        }

        $weekly = is_array($schedule['weekly'] ?? null) ? $schedule['weekly'] : null;
        if (is_array($weekly) && filled($weekly['time'] ?? null)) {
            $parts[] = 'semanal '.$weekly['time'];
        }

        if (($schedule['mode'] ?? null) === 'cron' && filled($schedule['cron'] ?? null)) {
            $parts[] = 'cron '.$schedule['cron'];
        }

        return $parts === [] ? 'sem gatilho' : implode(' · ', $parts);
    }
}
