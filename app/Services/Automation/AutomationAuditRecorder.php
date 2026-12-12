<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\AutomationSkipReason;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use Illuminate\Support\Str;

final class AutomationAuditRecorder
{
    /**
     * @param  array<string, mixed>  $evaluationMeta
     */
    public function recordSkipped(
        AgentAutomation $automation,
        string $triggerKind,
        AutomationSkipReason $reason,
        ?CommercialDocument $document = null,
        ?FinancialTitle $financialTitle = null,
        array $evaluationMeta = [],
        ?string $originalIdempotencyKey = null,
        ?FiscalDocument $fiscalDocument = null,
    ): AgentRun {
        $auditKey = $this->auditIdempotencyKey($automation, $reason, $originalIdempotencyKey, $document, $financialTitle, $fiscalDocument);

        if ($auditKey !== null) {
            $recent = AgentRun::query()
                ->where('agent_automation_id', $automation->id)
                ->where('idempotency_key', $auditKey)
                ->where('created_at', '>=', now()->subMinute())
                ->exists();

            if ($recent) {
                return AgentRun::query()
                    ->where('agent_automation_id', $automation->id)
                    ->where('idempotency_key', $auditKey)
                    ->latest('created_at')
                    ->firstOrFail();
            }
        }

        $meta = array_merge($evaluationMeta, [
            'skip_reason' => $reason->value,
        ]);

        if ($originalIdempotencyKey !== null) {
            $meta['original_idempotency_key'] = $originalIdempotencyKey;
        }

        $now = now();

        return AgentRun::query()->create([
            'agent_id' => $automation->agent_id,
            'agent_automation_id' => $automation->id,
            'trigger_kind' => $triggerKind,
            'subject_type' => self::subjectType($financialTitle, $fiscalDocument, $document),
            'subject_id' => self::subjectId($financialTitle, $fiscalDocument, $document),
            'idempotency_key' => $auditKey,
            'status' => 'skipped',
            'skip_reason' => $reason->value,
            'summary' => $reason->summaryLine(),
            'steps_log' => [$reason->summaryLine()],
            'evaluation_meta' => $meta,
            'started_at' => $now,
            'finished_at' => $now,
        ]);
    }

    private function auditIdempotencyKey(
        AgentAutomation $automation,
        AutomationSkipReason $reason,
        ?string $originalIdempotencyKey,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument = null,
    ): ?string {
        $subject = self::subjectId($financialTitle, $fiscalDocument, $document) ?? 'none';
        $base = "audit:{$automation->id}:{$reason->value}:{$subject}";

        if ($originalIdempotencyKey !== null) {
            return Str::limit("{$base}:{$originalIdempotencyKey}:".Str::uuid(), 191, '');
        }

        if ($reason === AutomationSkipReason::FlowDisabled) {
            return null;
        }

        return Str::limit("{$base}:".Str::uuid(), 191, '');
    }

    private static function subjectType(
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
        ?CommercialDocument $document,
    ): ?string {
        if ($financialTitle !== null) {
            return FinancialTitle::class;
        }

        if ($fiscalDocument !== null) {
            return FiscalDocument::class;
        }

        if ($document !== null) {
            return CommercialDocument::class;
        }

        return null;
    }

    private static function subjectId(
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
        ?CommercialDocument $document,
    ): ?string {
        return $financialTitle?->id ?? $fiscalDocument?->id ?? $document?->id;
    }
}
