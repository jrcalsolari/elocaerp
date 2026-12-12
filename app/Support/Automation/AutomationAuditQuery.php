<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\AgentRun;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class AutomationAuditQuery
{
    private const DEFAULT_DAYS = 7;

    private const PER_PAGE = 25;

    /**
     * @return array{
     *     filters: array<string, mixed>,
     *     rows: list<array<string, mixed>>,
     *     pagination: array<string, mixed>,
     *     selected_run: ?array<string, mixed>
     * }
     */
    public static function fromRequest(Request $request): array
    {
        $to = self::parseDate($request->string('audit_to')->toString())?->copy()->endOfDay()
            ?? Carbon::now()->endOfDay();
        $from = self::parseDate($request->string('audit_from')->toString())?->copy()->startOfDay()
            ?? $to->copy()->subDays(self::DEFAULT_DAYS)->startOfDay();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $flowId = $request->string('audit_flow')->toString() ?: null;
        $agentId = $request->string('audit_agent')->toString() ?: null;
        $q = trim($request->string('audit_q')->toString());
        $statuses = $request->input('audit_status');
        if (! is_array($statuses)) {
            $statuses = filled($statuses) ? [(string) $statuses] : [];
        }
        $statuses = array_values(array_filter($statuses, fn ($s) => is_string($s) && $s !== ''));

        $perPage = min(50, max(10, (int) $request->integer('audit_per_page', self::PER_PAGE)));

        $query = AgentRun::query()
            ->with(['automation:id,name', 'agent:id,name'])
            ->where(function ($builder) use ($from, $to) {
                $builder->whereBetween('started_at', [$from, $to])
                    ->orWhere(function ($nested) use ($from, $to) {
                        $nested->whereNull('started_at')
                            ->whereBetween('created_at', [$from, $to]);
                    });
            })
            ->orderByDesc('started_at')
            ->orderByDesc('created_at');

        if ($flowId !== null) {
            $query->where('agent_automation_id', $flowId);
        }

        if ($agentId !== null) {
            $query->where('agent_id', $agentId);
        }

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if ($q !== '') {
            $query->where(function ($builder) use ($q) {
                $builder->where('summary', 'like', "%{$q}%")
                    ->orWhere('error_message', 'like', "%{$q}%")
                    ->orWhere('skip_reason', 'like', "%{$q}%");
            });
        }

        $selectedRunId = $request->string('audit_run')->toString() ?: null;
        $selectedRun = null;

        if ($selectedRunId !== null) {
            $match = (clone $query)->whereKey($selectedRunId)->first();

            if ($match instanceof AgentRun) {
                $selectedRun = AutomationRunSerializer::serialize($match, true);
            }
        }

        $paginator = $query->paginate($perPage, ['*'], 'audit_page')->withQueryString();

        if ($selectedRun === null && $paginator->isNotEmpty()) {
            $first = $paginator->first();
            if ($first instanceof AgentRun) {
                $selectedRun = AutomationRunSerializer::serialize($first, true);
            }
        }

        return [
            'filters' => [
                'audit_from' => $from->toDateString(),
                'audit_to' => $to->toDateString(),
                'audit_flow' => $flowId,
                'audit_agent' => $agentId,
                'audit_status' => $statuses,
                'audit_q' => $q,
                'audit_run' => $selectedRun['id'] ?? null,
            ],
            'rows' => AutomationRunSerializer::serializeMany($paginator->getCollection()),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'selected_run' => $selectedRun,
        ];
    }

    private static function parseDate(?string $value): ?Carbon
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
