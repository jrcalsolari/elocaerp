<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;

final class ActivationProjectAdvisorService
{
    public function __construct(
        private readonly ActivationProjectInsightsService $insights,
    ) {}

    /**
     * @return list<array{tone: string, title: string, body: string}>
     */
    public function recommendations(ActivationProject $project): array
    {
        $items = [];
        $insights = $this->insights->forProject($project);

        $effected = (int) ($insights['files_by_state'][ActivationFileState::Effected->value] ?? 0);
        $partnerReady = $this->countReadyStructural($project, ActivationProposalKind::Partner);
        $productReady = $this->countReadyStructural($project, ActivationProposalKind::Product);

        if ($effected >= 100 && $partnerReady < 50 && ($productReady > 0 || $partnerReady > 0)) {
            $items[] = [
                'tone' => 'indigo',
                'title' => 'Cadastros já no ERP',
                'body' => 'Ao reimportar um lote, parceiros que já foram aprovados em implantações anteriores não geram nova proposta — isso é esperado. Aprove produtos e naturezas pendentes e use o Diagnóstico fiscal. Para repetir centenas de parceiros do zero, resete o tenant demo ou use empresa nova.',
            ];
        }

        $errors = (int) ($insights['files_by_state'][ActivationFileState::Error->value] ?? 0);

        if ($errors > 0) {
            $items[] = [
                'tone' => 'amber',
                'title' => 'Arquivos com falha',
                'body' => "{$errors} arquivo(s) não foram efetivados. Revise o diagnóstico, ajuste filiais ou reprocese após corrigir o XML.",
            ];
        }

        $conflicts = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('match_status', ActivationProposalMatchStatus::Conflict)
            ->count();

        if ($conflicts > 0) {
            $items[] = [
                'tone' => 'amber',
                'title' => 'Conflitos de cadastro',
                'body' => "{$conflicts} proposta(s) divergem do cadastro atual. Ajuste o payload ou resolva manualmente antes da aprovação em lote.",
            ];
        }

        $commercialPending = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', 'commercial_document')
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        if ($commercialPending > 0) {
            $items[] = [
                'tone' => 'sky',
                'title' => 'Histórico comercial',
                'body' => "{$commercialPending} documento(s) comercial(is) aguardam aprovação. Eles não movimentam estoque — apenas registram o histórico.",
            ];
        }

        $skipped = (int) ($insights['files_by_state'][ActivationFileState::Skipped->value] ?? 0);

        if ($skipped > 0) {
            $items[] = [
                'tone' => 'gray',
                'title' => 'Arquivos auxiliares',
                'body' => "{$skipped} arquivo(s) (inutilização, eventos, NFS-e, CT-e, etc.) foram reconhecidos e ignorados na implantação — não são falhas de processamento.",
            ];
        }

        if ($items === []) {
            $items[] = [
                'tone' => 'emerald',
                'title' => 'Fluxo em dia',
                'body' => 'Nenhuma pendência crítica detectada. Continue revisando propostas e o checklist de prontidão.',
            ];
        }

        return $items;
    }

    private function countReadyStructural(ActivationProject $project, ActivationProposalKind $kind): int
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', $kind)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('review_state', ActivationProposalReviewState::Ready)
            ->count();
    }
}
