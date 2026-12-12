<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Support\Activation\ActivationFileListPresenter;
use App\Support\Activation\ActivationPresentation;
use App\Support\Activation\ActivationProcessedFileStates;
use App\Support\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class ActivationProjectIndexService
{
    private const PROJECT_LIST_LIMIT = 50;

    private const PROPOSALS_PER_PAGE = 12;

    /**
     * @var list<ActivationProposalKind>
     */
    /** Mesma ordem das abas em `PROPOSAL_KIND_ORDER` (frontend). */
    private const KIND_TAB_ORDER = [
        ActivationProposalKind::Branch,
        ActivationProposalKind::Warehouse,
        ActivationProposalKind::PaymentMethod,
        ActivationProposalKind::ProductSupplier,
        ActivationProposalKind::TaxGroupCreate,
        ActivationProposalKind::TaxGroupRules,
        ActivationProposalKind::ProductTaxGroup,
        ActivationProposalKind::FiscalFinding,
        ActivationProposalKind::Partner,
        ActivationProposalKind::Product,
        ActivationProposalKind::OperationNature,
        ActivationProposalKind::FinancialTitle,
        ActivationProposalKind::CommercialDocument,
    ];

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function projectSidebarRows(): Collection
    {
        $projects = ActivationProject::query()
            ->select(['id', 'name', 'status', 'period_start', 'period_end', 'created_at', 'import_committed_at'])
            ->latest('created_at')
            ->limit(self::PROJECT_LIST_LIMIT)
            ->get();

        if ($projects->isEmpty()) {
            return collect();
        }

        $ids = $projects->pluck('id')->all();

        $fileCounts = ActivationFile::query()
            ->whereIn('activation_project_id', $ids)
            ->selectRaw('activation_project_id, COUNT(*) as aggregate')
            ->groupBy('activation_project_id')
            ->pluck('aggregate', 'activation_project_id');

        $proposalCounts = ActivationProposal::query()
            ->whereIn('activation_project_id', $ids)
            ->selectRaw('activation_project_id, COUNT(*) as aggregate')
            ->groupBy('activation_project_id')
            ->pluck('aggregate', 'activation_project_id');

        return $projects->map(function (ActivationProject $project) use ($fileCounts, $proposalCounts) {
            return [
                'id' => $project->id,
                'name' => $project->name,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'files_count' => (int) ($fileCounts[$project->id] ?? 0),
                'proposals_count' => (int) ($proposalCounts[$project->id] ?? 0),
                'period_start' => $project->period_start?->format('Y-m-d'),
                'period_end' => $project->period_end?->format('Y-m-d'),
                'import_committed_at' => $project->import_committed_at?->toIso8601String(),
                'is_imported' => $project->import_committed_at !== null,
            ];
        });
    }

    /**
     * @return array{files_count: int, proposals_count: int, pending_proposals_count: int}
     */
    public function projectCounts(ActivationProject $project): array
    {
        $projectId = (string) $project->id;

        return [
            'files_count' => ActivationFile::query()->where('activation_project_id', $projectId)->count(),
            'proposals_count' => ActivationProposal::query()->where('activation_project_id', $projectId)->count(),
            'pending_proposals_count' => $this->reviewablePendingQuery($projectId)->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function resolveFilesStateFilter(Request $request): string
    {
        $state = $request->string('files_state')->toString();

        return in_array($state, ['all', 'error', 'processing', 'success', 'skipped'], true)
            ? $state
            : 'all';
    }

    /**
     * @return array{paginator: LengthAwarePaginator, state: string, page: int, per_page: int}
     */
    public function paginatedProjectFiles(Request $request, ActivationProject $project): array
    {
        $stateFilter = $this->resolveFilesStateFilter($request);
        $perPageRequest = Request::create('/', 'GET', [
            'per_page' => $request->input('files_per_page'),
        ]);
        $perPage = ListQuery::resolvePerPage($perPageRequest, 50);
        $page = max(1, $request->integer('files_page', 1));

        $listColumns = [
            'id',
            'activation_project_id',
            'original_name',
            'state',
            'detected_model',
            'identity_value',
            'error_message',
            'classification',
            'link_mode',
            'divergences',
            'fiscal_document_id',
            'created_at',
            'updated_at',
        ];

        $query = $project->files()
            ->select($listColumns)
            ->with('fiscalDocument:id,number,access_key,total')
            ->latest('activation_files.created_at');

        if ($stateFilter === 'error') {
            $query->where('state', ActivationFileState::Error);
        } elseif ($stateFilter === 'processing') {
            $query->whereIn('state', [
                ActivationFileState::Received,
                ActivationFileState::Interpreted,
                ActivationFileState::Validated,
            ]);
        } elseif ($stateFilter === 'success') {
            $query->whereIn('state', ActivationProcessedFileStates::successStates());
        } elseif ($stateFilter === 'skipped') {
            $query->where('state', ActivationFileState::Skipped);
        }

        $paginator = $query
            ->paginate($perPage, $listColumns, 'files_page', $page)
            ->through(fn (ActivationFile $file) => ActivationFileListPresenter::row($file));

        return [
            'paginator' => $paginator,
            'state' => $stateFilter,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    public function pendingProposalsByKind(string $projectId): array
    {
        return $this->reviewablePendingQuery($projectId)
            ->selectRaw('kind, COUNT(*) as aggregate')
            ->groupBy('kind')
            ->pluck('aggregate', 'kind')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * @param  list<ActivationProposalKind>  $fiscalKinds
     * @return array<string, int>
     */
    public function fiscalPendingByKind(string $projectId, array $fiscalKinds): array
    {
        $kindValues = array_map(fn (ActivationProposalKind $kind) => $kind->value, $fiscalKinds);

        $counts = $this->pendingDecisionQuery($projectId)
            ->whereIn('kind', $kindValues)
            ->selectRaw('kind, COUNT(*) as aggregate')
            ->groupBy('kind')
            ->pluck('aggregate', 'kind');

        $result = [];

        foreach ($fiscalKinds as $fiscalKind) {
            $result[$fiscalKind->value] = (int) ($counts[$fiscalKind->value] ?? 0);
        }

        return $result;
    }

    public function resolveProposalsKind(Request $request, array $pendingByKind): string
    {
        $requested = $request->string('proposals_kind')->toString();

        if ($requested !== '' && ActivationProposalKind::tryFrom($requested) instanceof ActivationProposalKind) {
            return $requested;
        }

        foreach (self::KIND_TAB_ORDER as $kind) {
            if (($pendingByKind[$kind->value] ?? 0) > 0) {
                return $kind->value;
            }
        }

        return ActivationProposalKind::Partner->value;
    }

    /**
     * @return array{paginator: LengthAwarePaginator, kind: string, page: int, per_page: int}
     */
    public function paginatedPendingProposals(Request $request, ActivationProject $project, array $pendingByKind): array
    {
        $kind = $this->resolveProposalsKind($request, $pendingByKind);
        $page = max(1, $request->integer('proposals_page', 1));
        $perPage = min(50, max(self::PROPOSALS_PER_PAGE, $request->integer('proposals_per_page', self::PROPOSALS_PER_PAGE)));

        $kindEnum = ActivationProposalKind::from($kind);

        $paginator = $this->pendingDecisionQuery((string) $project->id)
            ->where('kind', $kind)
            ->when(
                $kindEnum->requiresFiscalGateBeforeApproval(),
                fn ($query) => $query->where('review_state', ActivationProposalReviewState::Ready),
            )
            ->latest()
            ->paginate($perPage, [
                'id',
                'kind',
                'status',
                'match_status',
                'payload',
                'current_snapshot',
            ], 'proposals_page', $page)
            ->through(fn (ActivationProposal $proposal) => $this->proposalRow($proposal));

        return [
            'paginator' => $paginator,
            'kind' => $kind,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    public function paginatedSettledProposals(Request $request, ActivationProject $project): LengthAwarePaginator
    {
        $page = max(1, $request->integer('proposals_history_page', 1));
        $perPage = ListQuery::resolvePerPage(Request::create('/', 'GET', [
            'per_page' => $request->input('proposals_history_per_page'),
        ]), 25);

        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->whereIn('status', [ActivationProposalStatus::Approved, ActivationProposalStatus::Rejected])
            ->latest()
            ->paginate($perPage, [
                'id',
                'kind',
                'status',
                'match_status',
                'payload',
                'current_snapshot',
            ], 'proposals_history_page', $page)
            ->through(fn (ActivationProposal $proposal) => $this->proposalRow($proposal));
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewablePendingQuery(string $projectId): Builder
    {
        return $this->pendingDecisionQuery($projectId)
            ->where(function ($builder) {
                $builder->where('review_state', ActivationProposalReviewState::Ready)
                    ->orWhereIn('kind', [
                        ActivationProposalKind::TaxGroupCreate,
                        ActivationProposalKind::TaxGroupRules,
                        ActivationProposalKind::ProductTaxGroup,
                        ActivationProposalKind::FiscalFinding,
                        ActivationProposalKind::Branch,
                        ActivationProposalKind::Warehouse,
                        ActivationProposalKind::ProductSupplier,
                        ActivationProposalKind::PaymentMethod,
                    ]);
            });
    }

    private function pendingDecisionQuery(string $projectId): Builder
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->where('status', ActivationProposalStatus::Pending)
            ->where(function ($builder) {
                $builder->whereNull('decision')
                    ->orWhere('decision', ActivationProposalDecision::Pending);
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function proposalRow(ActivationProposal $proposal): array
    {
        return [
            'id' => $proposal->id,
            'kind' => $proposal->kind->value,
            'kind_label' => $proposal->kind->label(),
            'status' => $proposal->status->value,
            'status_label' => $proposal->status->label(),
            'match_status' => $proposal->match_status->value,
            'match_status_label' => $proposal->match_status->label(),
            'payload' => $proposal->payload,
            'commercial_type_label' => ActivationPresentation::commercialTypeLabel(
                $proposal->payload['commercial_type'] ?? null
            ),
            'current_snapshot' => $proposal->current_snapshot,
        ];
    }
}
