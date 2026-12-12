<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Support\Activation\ActivationFileChunkWalker;
use App\Support\Activation\ActivationProcessedFileStates;
use App\Support\Activation\DecimalScale;
use Illuminate\Support\Facades\DB;

final class ActivationProjectInsightsService
{
    private const AGGREGATE_CHUNK = 150;

    /**
     * @return array<string, mixed>
     */
    public function forProject(ActivationProject $project): array
    {
        $projectId = (string) $project->id;

        $stateCounts = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->selectRaw('state, COUNT(*) as aggregate')
            ->groupBy('state')
            ->pluck('aggregate', 'state');

        $byState = [];
        foreach (ActivationFileState::cases() as $state) {
            $byState[$state->value] = (int) ($stateCounts[$state->value] ?? 0);
        }

        $processingQueueCount = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->whereIn('state', [
                ActivationFileState::Received,
                ActivationFileState::Interpreted,
                ActivationFileState::Validated,
            ])
            ->count();

        $fiscalTotal = DB::table('activation_files')
            ->join('fiscal_documents', 'activation_files.fiscal_document_id', '=', 'fiscal_documents.id')
            ->where('activation_files.activation_project_id', $projectId)
            ->whereIn('activation_files.state', ActivationProcessedFileStates::successStateValues())
            ->sum('fiscal_documents.total');

        $totalValue = DecimalScale::sum([(string) ($fiscalTotal ?? '0')], 2);

        [$partnerCounts, $productCounts] = $this->aggregatePartnersAndProducts($projectId);
        $classificationSummary = $this->classificationSummaryForProject($projectId);

        arsort($partnerCounts);
        arsort($productCounts);

        $proposalsPending = ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        return [
            'files_by_state' => $byState,
            'files_total' => array_sum($byState),
            'processing_queue_count' => $processingQueueCount,
            'effected_value' => $totalValue,
            'top_partners' => array_slice(array_keys($partnerCounts), 0, 5),
            'top_products' => array_slice(array_keys($productCounts), 0, 5),
            'proposals_pending' => $proposalsPending,
            'classification_summary' => $classificationSummary,
        ];
    }

    /**
     * @return array{0: array<string, int>, 1: array<string, int>}
     */
    private function aggregatePartnersAndProducts(string $projectId): array
    {
        $partnerCounts = [];
        $productCounts = [];

        ActivationFileChunkWalker::forProject(
            $projectId,
            ActivationProcessedFileStates::successStateValues(),
            self::AGGREGATE_CHUNK,
            ['normalized'],
            function (ActivationFile $file) use (&$partnerCounts, &$productCounts) {
                $normalized = $file->normalized ?? [];

                foreach (['issuer', 'recipient'] as $role) {
                    $participant = $normalized['participants'][$role] ?? [];
                    $name = trim((string) ($participant['name'] ?? ''));

                    if ($name === '') {
                        continue;
                    }

                    $partnerCounts[$name] = ($partnerCounts[$name] ?? 0) + 1;
                }

                foreach ($normalized['items'] ?? [] as $item) {
                    $description = trim((string) ($item['description'] ?? ''));

                    if ($description === '') {
                        continue;
                    }

                    $productCounts[$description] = ($productCounts[$description] ?? 0) + 1;
                }
            },
        );

        return [$partnerCounts, $productCounts];
    }

    /**
     * @return array<string, int>
     */
    private function classificationSummaryForProject(string $projectId): array
    {
        $summary = [];

        ActivationFileChunkWalker::forProject(
            $projectId,
            ActivationProcessedFileStates::successStateValues(),
            self::AGGREGATE_CHUNK,
            ['classification'],
            function (ActivationFile $file) use (&$summary) {
                $class = (string) ($file->classification['commercial_class'] ?? 'indefinida');
                $summary[$class] = ($summary[$class] ?? 0) + 1;
            },
        );

        return $summary;
    }
}
