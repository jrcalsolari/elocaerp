<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Ncm;
use App\Services\Activation\Specialists\NcmDiagnosisReviewer;
use App\Services\Fiscal\NcmSyncService;

final class ActivationNcmValidationService
{
    public function __construct(
        private readonly ActivationNcmBatchValidationService $batch,
        private readonly ActivationNcmProposalBuilder $proposals,
        private readonly ActivationOfficialNcmMatcher $matcher,
        private readonly NcmSyncService $ncmSync,
        private readonly NcmDiagnosisReviewer $reviewer,
    ) {}

    /**
     * @return array{rows: list<array<string, mixed>>, proposals: int}
     */
    public function runForProject(ActivationProject $project): array
    {
        $this->ensureOfficialCatalog();
        $rows = $this->batch->collectForProject($project);
        $catalog = $this->vigenteCatalog();
        $enriched = [];

        foreach ($rows as $row) {
            if (! ($row['missing_in_catalog'] ?? false)) {
                $enriched[] = $row;

                continue;
            }

            $suggestion = $this->matcher->suggest(
                (string) $row['code'],
                is_array($row['sample_descriptions'] ?? null) ? $row['sample_descriptions'] : [],
                $catalog,
            );

            if ($suggestion === null) {
                $suggestion = [
                    'evidence' => 'NCM '.$row['code'].' não está na tabela vigente e a descrição do item não bastou para apontar um sucessor na mesma posição.',
                ];
            }

            $enriched[] = array_merge($row, $suggestion);
        }

        $enriched = $this->reviewer->gate($enriched);
        $proposalCount = $this->proposals->upsertFromBatch($project, $enriched);
        $this->retireResolvedCorrections($project, $rows);

        return [
            'rows' => $enriched,
            'proposals' => $proposalCount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function retireResolvedCorrections(ActivationProject $project, array $rows): void
    {
        $stillMissing = [];

        foreach ($rows as $row) {
            if (($row['missing_in_catalog'] ?? false) === true && ($row['code'] ?? '') !== '') {
                $stillMissing[] = 'product:ncm_correction:'.$row['code'];
            }
        }

        $query = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('natural_key', 'like', 'product:ncm_correction:%');

        if ($stillMissing !== []) {
            $query->whereNotIn('natural_key', $stillMissing);
        }

        $query->delete();
    }

    private function ensureOfficialCatalog(): void
    {
        if (app()->runningUnitTests() || Ncm::query()->exists()) {
            return;
        }

        $this->ncmSync->sync();
    }

    /**
     * @return list<array{code: string, description: string}>
     */
    private function vigenteCatalog(): array
    {
        $today = now()->toDateString();

        return Ncm::query()
            ->where(function ($query) use ($today): void {
                $query->whereNull('end_date')->orWhere('end_date', '>=', $today);
            })
            ->get(['code', 'description'])
            ->map(fn (Ncm $ncm): array => [
                'code' => (string) $ncm->code,
                'description' => (string) $ncm->description,
            ])
            ->all();
    }
}
