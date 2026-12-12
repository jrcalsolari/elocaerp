<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\OperationNature;

final class ActivationNatureProposalService
{
    public function proposeForProject(string $projectId): void
    {
        $cfopCounts = [];

        $files = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->whereNotNull('normalized')
            ->get();

        foreach ($files as $file) {
            foreach ($file->normalized['items'] ?? [] as $item) {
                $cfop = (string) ($item['cfop'] ?? '');

                if ($cfop === '') {
                    continue;
                }

                $cfopCounts[$cfop] = ($cfopCounts[$cfop] ?? 0) + 1;
            }
        }

        foreach ($cfopCounts as $cfop => $count) {
            $cfop = (string) $cfop;

            if ($count < 2) {
                continue;
            }

            $existing = OperationNature::query()
                ->where('cfop_internal', $cfop)
                ->orWhere('cfop_interstate', $cfop)
                ->first();

            $naturalKey = 'nature:'.$cfop;

            if ($existing !== null) {
                continue;
            }

            $classified = $this->classifyCfop($cfop);

            $proposal = ActivationProposal::query()->firstOrNew([
                'activation_project_id' => $projectId,
                'natural_key' => $naturalKey,
            ]);

            $isNew = ! $proposal->exists;

            $proposal->fill([
                'kind' => ActivationProposalKind::OperationNature,
                'status' => ActivationProposalStatus::Pending,
                'match_status' => ActivationProposalMatchStatus::New,
                'payload' => [
                    'name' => 'Natureza sugerida CFOP '.$cfop,
                    'pattern' => $classified['pattern'],
                    'direction' => $classified['direction'],
                    'cfop_internal' => $classified['cfop_internal'],
                    'cfop_interstate' => $classified['cfop_interstate'],
                    'occurrences' => $count,
                ],
                'current_snapshot' => null,
            ]);

            if ($isNew) {
                $proposal->review_state = ActivationProposalReviewState::Ready;
            }

            $proposal->save();
        }
    }

    /**
     * Primeiro dígito do CFOP: 1/2/3 entrada, 5/6/7 saída; 1/5 dentro do estado, 2/3/6/7 fora.
     *
     * @return array{pattern: string, direction: string, cfop_internal: ?string, cfop_interstate: ?string}
     */
    private function classifyCfop(string $cfop): array
    {
        $group = $cfop[0] ?? '';
        $outbound = in_array($group, ['5', '6', '7'], true);

        return [
            'pattern' => $outbound ? 'sale' : 'purchase',
            'direction' => $outbound ? 'outbound' : 'inbound',
            'cfop_internal' => in_array($group, ['1', '5'], true) ? $cfop : null,
            'cfop_interstate' => in_array($group, ['2', '3', '6', '7'], true) ? $cfop : null,
        ];
    }
}
