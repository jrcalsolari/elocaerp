<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Enums\AutomationSkipReason;
use App\Models\AgentRun;
use Illuminate\Support\Collection;

final class AutomationRunSerializer
{
    /**
     * @return array<string, mixed>
     */
    public static function serialize(AgentRun $run, bool $includeChildren = false): array
    {
        $started = $run->started_at ?? $run->created_at;
        $finished = $run->finished_at;
        $durationSeconds = null;

        if ($started !== null && $finished !== null) {
            $durationSeconds = (int) $finished->diffInSeconds($started, true);
        }

        $skipReason = filled($run->skip_reason)
            ? AutomationSkipReason::tryFrom((string) $run->skip_reason)
            : null;

        $payload = [
            'id' => $run->id,
            'status' => $run->status,
            'status_label' => self::statusLabel((string) $run->status),
            'summary' => $run->summary,
            'error_message' => $run->error_message,
            'trigger_kind' => $run->trigger_kind,
            'trigger_label' => self::triggerLabel((string) $run->trigger_kind),
            'used_internet' => (bool) $run->used_internet,
            'steps_log' => is_array($run->steps_log) ? $run->steps_log : [],
            'context' => $run->context,
            'evaluation_meta' => is_array($run->evaluation_meta) ? $run->evaluation_meta : [],
            'skip_reason' => $run->skip_reason,
            'skip_reason_label' => $skipReason?->label(),
            'automation_id' => $run->agent_automation_id,
            'automation_name' => $run->automation?->name,
            'agent_id' => $run->agent_id,
            'agent_name' => $run->agent?->name,
            'subject_type' => $run->subject_type,
            'subject_id' => $run->subject_id,
            'subject_link' => AutomationRunSubjectPresenter::forRun($run->subject_type, $run->subject_id),
            'parent_run_id' => $run->parent_run_id,
            'root_run_id' => $run->root_run_id,
            'invoke_depth' => $run->invoke_depth,
            'started_at' => $started?->toIso8601String(),
            'finished_at' => $finished?->toIso8601String(),
            'created_at' => $run->created_at?->toIso8601String(),
            'duration_seconds' => $durationSeconds,
        ];

        if ($includeChildren) {
            $payload['child_runs'] = self::childRuns($run);
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function childRuns(AgentRun $run): array
    {
        $rootId = $run->root_run_id ?? $run->id;

        return AgentRun::query()
            ->with(['automation:id,name', 'agent:id,name'])
            ->where('root_run_id', $rootId)
            ->where('id', '!=', $run->id)
            ->orderBy('started_at')
            ->get()
            ->map(fn (AgentRun $child) => self::serialize($child, false))
            ->all();
    }

    /**
     * @param  Collection<int, AgentRun>  $runs
     * @return list<array<string, mixed>>
     */
    public static function serializeMany(Collection $runs): array
    {
        return $runs->map(fn (AgentRun $run) => self::serialize($run, false))->all();
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'completed' => 'Concluída',
            'failed' => 'Falhou',
            'running' => 'Em execução',
            'skipped' => 'Ignorada',
            default => ucfirst($status),
        };
    }

    public static function triggerLabel(string $kind): string
    {
        return match ($kind) {
            'event' => 'Evento',
            'interval' => 'Intervalo',
            'schedule' => 'Agendamento',
            'manual' => 'Manual',
            default => ucfirst($kind),
        };
    }
}
