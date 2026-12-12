<?php

namespace App\Ai\Capabilities\Audit\Checks;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditResult;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Visita concluída sem nenhum registro do que foi feito: nem formulário de conclusão, nem assinatura, nem foto.
 * Sem esse registro a empresa não comprova o atendimento ao cliente nem sustenta a cobrança.
 */
class CompletedVisitWithoutReportCheck implements AuditCheck
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'audit.completed_visit_without_report';
    }

    public function label(): string
    {
        return 'Visitas concluídas sem registro do atendimento';
    }

    public function permission(): string
    {
        return 'field.visits.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_FIELD && $scope->agentKey !== 'field-expenses';
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $days = (int) config('ai_capabilities.completed_visit_report_days', 30);

        $query = $this->table('field_visits')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'field_visits.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereNull('field_visits.archived_at')
            ->where('field_visits.status', 'completed')
            ->where('field_visits.updated_at', '>=', now()->subDays($days))
            ->whereNull('field_visits.signed_at')
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('field_form_submissions')
                ->whereColumn('field_form_submissions.field_visit_id', 'field_visits.id')
                ->where('field_form_submissions.context', 'complete'))
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('field_visit_signatures')
                ->whereColumn('field_visit_signatures.field_visit_id', 'field_visits.id'))
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('field_visit_attachments')
                ->whereColumn('field_visit_attachments.field_visit_id', 'field_visits.id'));

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($visitId = $scope->recordId('field_visit')) {
            $query->where('field_visits.id', $visitId);
        }

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_documents.id', $documentId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return AuditResult::passed($this, "Toda visita concluída nos últimos {$days} dias tem formulário, assinatura ou foto do atendimento.");
        }

        $rows = (clone $query)->orderByDesc('field_visits.updated_at')->limit(10)
            ->get(['field_visits.id', 'field_visits.sequence', 'commercial_documents.number']);

        return AuditResult::failed(
            $this,
            "{$count} visita(s) concluída(s) nos últimos {$days} dias sem formulário de conclusão, assinatura ou foto: o atendimento não está comprovado.",
            'medium',
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'field_visit',
                'id' => $row->id,
                'label' => trim(($row->number ? "O.S. {$row->number} · " : '').'visita #'.$row->sequence),
            ])->all(),
        );
    }
}
