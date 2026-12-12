<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationProposalKind;
use App\Http\Controllers\Concerns\EnsuresActivationProjectMutable;
use App\Http\Controllers\Concerns\HandlesInertiaPartialReload;
use App\Http\Controllers\Controller;
use App\Jobs\Activation\ActivationBulkApproveProposalsJob;
use App\Jobs\Activation\ActivationImportCommitJob;
use App\Jobs\Activation\ActivationPostCollectionAnalysisJob;
use App\Jobs\Activation\ProcessActivationZipArchiveJob;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationDiagnosticSliceService;
use App\Services\Activation\ActivationEntityDiscoverySummaryService;
use App\Services\Activation\ActivationFileDismissalService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationFiscalDiagnosticDashboardService;
use App\Services\Activation\ActivationFiscalGateService;
use App\Services\Activation\ActivationFiscalReviewService;
use App\Services\Activation\ActivationImplantationJourneyService;
use App\Services\Activation\ActivationImportCommitService;
use App\Services\Activation\ActivationImportCommitTaskService;
use App\Services\Activation\ActivationLongRunningTaskCoordinator;
use App\Services\Activation\ActivationProjectAdvisorService;
use App\Services\Activation\ActivationProjectIndexService;
use App\Services\Activation\ActivationProjectInsightsService;
use App\Services\Activation\ActivationProjectProgressBroadcaster;
use App\Services\Activation\ActivationProjectService;
use App\Services\Activation\ActivationProposalBulkTaskService;
use App\Services\Activation\ActivationProposalDecisionService;
use App\Services\Activation\ActivationProposalMutationService;
use App\Services\Activation\ActivationReadinessService;
use App\Services\Activation\ActivationXmlIntakeService;
use App\Support\Authorization\PermissionChecker;
use App\Support\Http\LambdaPayload;
use App\Support\Storage\TemporaryObjectTransfer;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;

class ActivationController extends Controller
{
    use EnsuresActivationProjectMutable;
    use HandlesInertiaPartialReload;

    private const SESSION_SELECTED_PROJECT = 'activation.selected_project_id';

    public function __construct(
        private readonly ActivationProjectService $projects,
        private readonly ActivationFilePipelineService $pipeline,
        private readonly ActivationApprovalService $approval,
        private readonly ActivationReadinessService $readiness,
        private readonly ActivationProjectInsightsService $insights,
        private readonly ActivationProjectAdvisorService $advisor,
        private readonly ActivationProposalMutationService $proposalMutation,
        private readonly ActivationProjectIndexService $projectIndex,
        private readonly ActivationFiscalGateService $fiscalGate,
        private readonly ActivationFiscalReviewService $fiscalReview,
        private readonly ActivationImplantationJourneyService $journey,
        private readonly ActivationProposalDecisionService $proposalDecisions,
        private readonly ActivationEntityDiscoverySummaryService $entityDiscovery,
        private readonly ActivationFiscalDiagnosticDashboardService $diagnosticDashboard,
        private readonly ActivationDiagnosticSliceService $diagnosticSlice,
        private readonly ActivationFileDismissalService $fileDismissal,
        private readonly ActivationProposalBulkTaskService $proposalBulkTask,
        private readonly ActivationImportCommitService $importCommit,
        private readonly ActivationImportCommitTaskService $importCommitTask,
        private readonly ActivationProjectProgressBroadcaster $progressBroadcaster,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizeActivation('platform.activation.view');

        $selectedId = $this->resolveSelectedProjectId($request);
        $partialOnly = $this->inertiaPartialProps($request);

        $projectRows = $this->projectIndex->projectSidebarRows();

        $selected = null;
        $files = [];
        $fileFilters = null;
        $proposals = [];
        $proposalsPendingByKind = [];
        $proposalFilters = null;
        $proposalHistory = [];
        $proposalHistoryFilters = null;
        $checklist = null;
        $projectInsights = null;
        $advisorNotes = null;
        $fiscalAnalysisReport = null;
        $fiscalPendingByKind = [];
        $fiscalGate = null;
        $journeyState = null;
        $entityDiscoverySummary = null;
        $diagnosticDashboardData = null;
        $diagnosticFilters = null;
        $diagnosticSlice = null;
        $longRunningTask = null;

        if ($selectedId !== null) {
            $project = ActivationProject::query()->find($selectedId);
        } else {
            $project = ActivationProject::query()->latest()->first();
        }

        if ($project !== null) {
            app(ActivationLongRunningTaskCoordinator::class)->reconcile($project);
            $project->refresh();

            $this->rememberSelectedProject($request, (string) $project->id);

            if ($this->inertiaNeedsProps($partialOnly, ['selectedProject'])) {
                $projectCounts = $this->projectIndex->projectCounts($project);
                $deleteEligibility = $this->projects->deleteEligibility($project);

                $selected = [
                    'id' => $project->id,
                    'name' => $project->name,
                    'objective' => $project->objective,
                    'segment' => $project->segment,
                    'status' => $project->status->value,
                    'status_label' => $project->status->label(),
                    'rental_confirmed' => $project->rental_confirmed,
                    'can_delete' => $deleteEligibility['allowed'],
                    'delete_block_reason' => $deleteEligibility['reason'],
                    'files_count' => $projectCounts['files_count'],
                    'proposals_count' => $projectCounts['proposals_count'],
                    'pending_proposals_count' => $projectCounts['pending_proposals_count'],
                    'import_committed_at' => $project->import_committed_at?->toIso8601String(),
                    'is_imported' => $project->import_committed_at !== null,
                    'implantation_phase' => $project->implantation_phase?->value,
                ];
            }

            if ($this->inertiaNeedsProps($partialOnly, ['proposals', 'proposalsPendingByKind', 'proposalFilters'])) {
                $proposalsPendingByKind = $this->projectIndex->pendingProposalsByKind((string) $project->id);
                $proposalPage = $this->projectIndex->paginatedPendingProposals($request, $project, $proposalsPendingByKind);
                $proposals = $proposalPage['paginator'];
                $proposalFilters = [
                    'kind' => $proposalPage['kind'],
                    'page' => $proposalPage['page'],
                    'per_page' => $proposalPage['per_page'],
                ];
            }

            if ($this->inertiaNeedsProps($partialOnly, ['files', 'fileFilters'])) {
                $filePage = $this->projectIndex->paginatedProjectFiles($request, $project);
                $files = $filePage['paginator'];
                $fileFilters = [
                    'page' => $filePage['page'],
                    'per_page' => $filePage['per_page'],
                    'state' => $filePage['state'],
                ];
            }

            if ($this->inertiaNeedsProps($partialOnly, ['proposalHistory', 'proposalHistoryFilters'])) {
                $proposalHistory = $this->projectIndex->paginatedSettledProposals($request, $project);
                $proposalHistoryFilters = [
                    'page' => $proposalHistory->currentPage(),
                    'per_page' => $proposalHistory->perPage(),
                ];
            }

            if ($this->inertiaNeedsProps($partialOnly, ['readiness'])) {
                $checklist = $this->readiness->checklist($project);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['insights'])) {
                $projectInsights = $this->insights->forProject($project);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['advisor'])) {
                $advisorNotes = $this->advisor->recommendations($project);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['fiscalAnalysisReport'])) {
                $fiscalAnalysisReport = $project->fiscal_analysis_report ?? null;
            }

            if ($this->inertiaNeedsProps($partialOnly, ['fiscalGate'])) {
                $fiscalGate = $this->fiscalGate->summary($project);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['journey'])) {
                $journeyState = $this->journey->forProject($project);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['entityDiscovery'])) {
                $entityDiscoverySummary = $this->entityDiscovery->forProject($project);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['diagnosticDashboard', 'diagnosticSlice', 'diagnosticFilters'])) {
                $diagnosticDashboardData = $this->diagnosticDashboard->forProject($project);
                $diagnosticFilters = $this->diagnosticSlice->filtersFromRequest($request);
                $report = $project->fiscal_analysis_report ?? [];
                $sliceResult = $this->diagnosticSlice->paginate(
                    $project,
                    is_array($report) ? $report : [],
                    $diagnosticFilters['slice'],
                    $diagnosticFilters['page'],
                    $diagnosticFilters['per_page'],
                    $diagnosticFilters['search'],
                );
                $diagnosticSlice = $sliceResult['paginator'] ?? null;
            }

            if ($this->inertiaNeedsProps($partialOnly, ['fiscalPendingByKind'])) {
                $fiscalKinds = [
                    ActivationProposalKind::TaxGroupCreate,
                    ActivationProposalKind::TaxGroupRules,
                    ActivationProposalKind::ProductTaxGroup,
                    ActivationProposalKind::FiscalFinding,
                ];
                $fiscalPendingByKind = $this->projectIndex->fiscalPendingByKind((string) $project->id, $fiscalKinds);
            }

            if ($this->inertiaNeedsProps($partialOnly, ['longRunningTask'])) {
                $longRunningTask = $project->long_running_task;
            }
        }

        return Inertia::render('Platform/Activation/Index', [
            'projects' => $projectRows,
            'selectedProject' => $selected,
            'files' => $files,
            'fileFilters' => $fileFilters,
            'proposals' => $proposals,
            'proposalsPendingByKind' => $proposalsPendingByKind,
            'proposalFilters' => $proposalFilters,
            'proposalHistory' => $proposalHistory,
            'proposalHistoryFilters' => $proposalHistoryFilters,
            'readiness' => $checklist,
            'insights' => $projectInsights,
            'advisor' => $advisorNotes,
            'fiscalAnalysisReport' => $fiscalAnalysisReport,
            'fiscalPendingByKind' => $fiscalPendingByKind,
            'fiscalGate' => $fiscalGate,
            'journey' => $journeyState,
            'deferErpCommit' => (bool) config('activation.defer_erp_commit', true),
            'entityDiscovery' => $entityDiscoverySummary,
            'diagnosticDashboard' => $diagnosticDashboardData,
            'diagnosticFilters' => $diagnosticFilters,
            'diagnosticSlice' => $diagnosticSlice,
            'longRunningTask' => $longRunningTask ?? $project?->long_running_task,
            'permissions' => [
                'upload' => $this->canActivation('platform.activation.upload'),
                'approve' => $this->canActivation('platform.activation.approve'),
                'manage' => $this->canActivation('platform.activation.manage'),
            ],
        ]);
    }

    public function destroyProject(Request $request, ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.manage');

        try {
            $deletedId = (string) $project->id;
            $this->projects->delete($project);

            if ($request->session()->get(self::SESSION_SELECTED_PROJECT) === $deletedId) {
                $request->session()->forget(self::SESSION_SELECTED_PROJECT);
            }
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['delete' => $exception->getMessage()]);
        }

        return redirect()
            ->route('platform.activation.index')
            ->with('success', 'Projeto de implantação excluído.');
    }

    public function storeProject(Request $request): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'segment' => ['nullable', 'string', 'max:120'],
            'responsible_name' => ['nullable', 'string', 'max:120'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
        ]);

        $project = $this->projects->create($data, $request->user()?->getKey());

        $this->rememberSelectedProject($request, (string) $project->id);

        return redirect()
            ->route('platform.activation.index')
            ->with('success', 'Projeto de implantação criado.');
    }

    public function storeFile(Request $request, ActivationProject $project): RedirectResponse|JsonResponse
    {
        $this->authorizeActivation('platform.activation.upload');
        $this->ensureActivationProjectMutable($project);

        if ($request->exists('temporary_uploads')) {
            return $this->storeTemporaryUploads($request, $project);
        }

        $queued = 0;

        if ($request->hasFile('archive')) {
            if (app(LambdaPayload::class)->exceeds((int) $request->file('archive')->getSize())) {
                return $this->uploadRejectedResponse(
                    $request,
                    'Este arquivo passa do limite de 6 MB da aplicação. Envie pela URL pré-assinada.',
                    422,
                );
            }

            $request->validate([
                'archive' => ['required', 'file', 'mimes:zip', 'max:512000'],
                'upload_files_total' => ['sometimes', 'integer', 'min:1'],
            ]);

            $archivePath = $request->file('archive')->store(
                sprintf('activation/%s/archives', $project->id),
                UserFileStorage::name(),
            );

            $tenantId = tenant('id');

            if (! is_string($tenantId) || $tenantId === '') {
                return $this->uploadRejectedResponse($request, 'Tenant não inicializado para importação.', 422);
            }

            ProcessActivationZipArchiveJob::dispatch($tenantId, (string) $project->id, $archivePath);

            $this->rememberSelectedProject($request, (string) $project->id);

            $successMessage = 'Arquivo recebido. As notas serão importadas em instantes.';

            if ($request->expectsJson()) {
                session()->flash('success', $successMessage);

                return response()->json([
                    'queued' => 0,
                    'batch_index' => 1,
                    'batch_total' => 1,
                    'upload_complete' => true,
                    'archive' => true,
                    'message' => $successMessage,
                ]);
            }

            return redirect()->back(fallback: route('platform.activation.index'))->with('success', $successMessage);
        }

        if ($request->hasFile('xml')) {
            if (app(LambdaPayload::class)->exceeds((int) $request->file('xml')->getSize())) {
                return $this->uploadRejectedResponse(
                    $request,
                    'Este arquivo passa do limite de 6 MB da aplicação. Envie pela URL pré-assinada.',
                    422,
                );
            }

            $request->validate([
                'xml' => ['required', 'file', 'extensions:xml', 'max:51200'],
                'upload_batch_index' => ['sometimes', 'integer', 'min:1'],
                'upload_batch_total' => ['sometimes', 'integer', 'min:1'],
                'upload_files_total' => ['sometimes', 'integer', 'min:1'],
            ]);
            $this->pipeline->receive($project, $request->file('xml'));
            $queued = 1;
        } else {
            $request->validate([
                'xml_files' => ['required', 'array', 'min:1'],
                'xml_files.*' => ['file', 'extensions:xml', 'max:51200'],
                'upload_batch_index' => ['sometimes', 'integer', 'min:1'],
                'upload_batch_total' => ['sometimes', 'integer', 'min:1'],
                'upload_files_total' => ['sometimes', 'integer', 'min:1'],
                'upload_batch_size' => ['sometimes', 'integer', 'min:1'],
            ]);
            $uploads = $request->file('xml_files') ?? [];
            $batchBytes = 0;

            foreach ($uploads as $upload) {
                if ($upload instanceof UploadedFile) {
                    $batchBytes += (int) $upload->getSize();
                }
            }

            if (app(LambdaPayload::class)->exceeds($batchBytes)) {
                return $this->uploadRejectedResponse(
                    $request,
                    'Este envio passa do limite de 6 MB da aplicação. Envie os arquivos pela URL pré-assinada.',
                    422,
                );
            }

            $expectedInBatch = $request->integer('upload_batch_size', count($uploads));

            if ($expectedInBatch > 0 && count($uploads) < $expectedInBatch) {
                Log::warning('activation.upload.truncated', [
                    'project_id' => $project->id,
                    'expected' => $expectedInBatch,
                    'received' => count($uploads),
                ]);

                return $this->uploadRejectedResponse(
                    $request,
                    'Nem todas as notas deste envio chegaram. Tente enviar menos arquivos de uma vez ou use um arquivo .zip.',
                    422,
                );
            }

            $files = $this->pipeline->receiveMany($project, $uploads);
            $queued = count($files);
        }

        $this->rememberSelectedProject($request, (string) $project->id);

        $batchTotal = $request->integer('upload_batch_total');
        $batchIndex = $request->integer('upload_batch_index');
        $isMultipartBatch = $batchTotal > 1;
        $isLastBatch = ! $isMultipartBatch || $batchIndex >= $batchTotal;

        $reportedTotal = $request->integer('upload_files_total', $queued);
        $this->rememberXmlIntake($project, $batchIndex, $batchTotal, $reportedTotal, $isLastBatch);
        $successMessage = $isLastBatch
            ? "{$reportedTotal} nota(s) importada(s) com sucesso."
            : "{$queued} nota(s) importada(s) nesta etapa.";

        if ($request->expectsJson()) {
            $payload = [
                'queued' => $queued,
                'batch_index' => $batchIndex,
                'batch_total' => $batchTotal,
                'upload_complete' => $isLastBatch,
            ];

            if ($isLastBatch) {
                session()->flash('success', $successMessage);
                $payload['message'] = $successMessage;
            }

            return response()->json($payload);
        }

        $redirect = redirect()->back(fallback: route('platform.activation.index'));

        if (! $isLastBatch) {
            return $redirect;
        }

        return $redirect->with('success', $successMessage);
    }

    private function storeTemporaryUploads(Request $request, ActivationProject $project): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'temporary_uploads' => ['required', 'array', 'min:1', 'max:20'],
            'temporary_uploads.*.key' => ['required', 'string', 'max:500'],
            'temporary_uploads.*.name' => ['required', 'string', 'max:255'],
            'upload_batch_index' => ['sometimes', 'integer', 'min:1'],
            'upload_batch_total' => ['sometimes', 'integer', 'min:1'],
            'upload_files_total' => ['sometimes', 'integer', 'min:1'],
        ]);

        $transfer = app(TemporaryObjectTransfer::class);
        $uploads = $data['temporary_uploads'];
        $extensions = [];

        foreach ($uploads as $upload) {
            $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));

            if (! in_array($extension, ['zip', 'xml'], true)) {
                return $this->uploadRejectedResponse($request, 'Envie apenas XML ou ZIP.', 422);
            }

            $extensions[] = $extension;
        }

        if (in_array('zip', $extensions, true) && count($uploads) !== 1) {
            return $this->uploadRejectedResponse($request, 'Envie o ZIP sozinho.', 422);
        }

        $tenantId = tenant('id');

        if (! is_string($tenantId) || $tenantId === '') {
            return $this->uploadRejectedResponse($request, 'Tenant não inicializado para importação.', 422);
        }

        if ($extensions[0] === 'zip') {
            $key = $uploads[0]['key'];
            $size = $transfer->size($key);

            if ($size > 512000 * 1024) {
                $transfer->deleteIncoming($key);

                return $this->uploadRejectedResponse($request, 'O ZIP passa de 500 MB.', 422);
            }

            $archivePath = sprintf('activation/%s/archives/%s.zip', $project->id, (string) Str::uuid());
            $transfer->importToUploads($key, $archivePath);
            app(ActivationXmlIntakeService::class)->markReceiving($project, 0, 1, 0);
            ProcessActivationZipArchiveJob::dispatch($tenantId, (string) $project->id, $archivePath);
            $this->rememberSelectedProject($request, (string) $project->id);

            $successMessage = 'Arquivo recebido. As notas serão importadas em instantes.';

            if ($request->expectsJson()) {
                session()->flash('success', $successMessage);

                return response()->json([
                    'queued' => 0,
                    'batch_index' => 1,
                    'batch_total' => 1,
                    'upload_complete' => true,
                    'archive' => true,
                    'message' => $successMessage,
                ]);
            }

            return redirect()->back(fallback: route('platform.activation.index'))->with('success', $successMessage);
        }

        $queued = 0;

        foreach ($uploads as $upload) {
            $size = $transfer->size($upload['key']);

            if ($size > 51200 * 1024) {
                $transfer->deleteIncoming($upload['key']);

                return $this->uploadRejectedResponse($request, 'Cada XML pode ter no máximo 50 MB.', 422);
            }

            $this->pipeline->receiveFromTemporary($project, $upload['name'], $upload['key']);
            $queued++;
        }

        $this->rememberSelectedProject($request, (string) $project->id);

        $batchTotal = $request->integer('upload_batch_total');
        $batchIndex = $request->integer('upload_batch_index');
        $isMultipartBatch = $batchTotal > 1;
        $isLastBatch = ! $isMultipartBatch || $batchIndex >= $batchTotal;
        $reportedTotal = $request->integer('upload_files_total', $queued);
        $this->rememberXmlIntake($project, $batchIndex, $batchTotal, $reportedTotal, $isLastBatch);
        $successMessage = $isLastBatch
            ? "{$reportedTotal} nota(s) importada(s) com sucesso."
            : "{$queued} nota(s) importada(s) nesta etapa.";

        if ($request->expectsJson()) {
            $payload = [
                'queued' => $queued,
                'batch_index' => $batchIndex,
                'batch_total' => $batchTotal,
                'upload_complete' => $isLastBatch,
            ];

            if ($isLastBatch) {
                session()->flash('success', $successMessage);
                $payload['message'] = $successMessage;
            }

            return response()->json($payload);
        }

        $redirect = redirect()->back(fallback: route('platform.activation.index'));

        if (! $isLastBatch) {
            return $redirect;
        }

        return $redirect->with('success', $successMessage);
    }

    private function rememberXmlIntake(
        ActivationProject $project,
        int $batchIndex,
        int $batchTotal,
        int $expectedFiles,
        bool $complete,
    ): void {
        $intake = app(ActivationXmlIntakeService::class);

        if ($complete) {
            $intake->markComplete($project, $expectedFiles);

            return;
        }

        $intake->markReceiving($project, max(1, $batchIndex), max(1, $batchTotal), $expectedFiles);
    }

    private function uploadRejectedResponse(Request $request, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->with('error', $message);
    }

    public function reprocessFile(Request $request, ActivationFile $file): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.upload');
        $this->ensureActivationProjectMutable($file->project);

        $this->pipeline->reprocess($file);

        return $this->redirectKeepingFileList($request, $file->project, 'Nota enviada para processamento novamente.');
    }

    public function reprocessFailedFiles(Request $request, ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.upload');
        $this->ensureActivationProjectMutable($project);

        $count = $this->pipeline->reprocessErrors($project);

        if ($count === 0) {
            return $this->redirectKeepingFileList($request, $project, 'Nenhuma nota com falha para reprocessar.');
        }

        return $this->redirectKeepingFileList($request, $project, "{$count} nota(s) com falha enviada(s) para processamento.");
    }

    public function updateProposal(Request $request, ActivationProposal $proposal): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.approve');
        $this->ensureActivationProjectMutable($proposal->project);

        $this->proposalMutation->updatePayload($proposal, $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'document' => ['sometimes', 'string', 'max:30'],
            'trade_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'state_registration' => ['sometimes', 'nullable', 'string', 'max:30'],
            'unit' => ['sometimes', 'string', 'max:10'],
            'gtin' => ['sometimes', 'nullable', 'string', 'max:20'],
            'ncm' => ['sometimes', 'nullable', 'string', 'max:12'],
            'supplier_code' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]));

        return back()->with('success', 'Proposta atualizada.');
    }

    public function bulkApprove(Request $request, ActivationProject $project): RedirectResponse|JsonResponse
    {
        $this->authorizeActivation('platform.activation.approve');
        $this->ensureActivationProjectMutable($project);

        $data = $request->validate([
            'kind' => ['nullable', 'string'],
        ]);

        $kind = isset($data['kind']) ? ActivationProposalKind::tryFrom($data['kind']) : null;
        $asyncThreshold = max(1, (int) config('activation.bulk_approve.async_threshold', 40));

        try {
            $this->proposalBulkTask->assertNotRunning($project);

            $pending = config('activation.defer_erp_commit', true)
                ? $this->approval->countBulkAcceptApprovable($project->id, $kind)
                : $this->approval->countApprovablePending($project->id, $kind);
            $userId = $request->user()?->id;

            if ($pending === 0) {
                throw new InvalidArgumentException(
                    config('activation.defer_erp_commit', true)
                        ? 'Nenhuma proposta elegível para aceite em massa no momento. Itens com conflito, achados fiscais ou bloqueados pela revisão tributária não entram no lote.'
                        : 'Nenhuma proposta elegível para aprovação em massa no momento.',
                );
            }

            if ($pending > $asyncThreshold && is_string($userId)) {
                $kindLabel = $kind?->label() ?? null;
                $this->proposalBulkTask->start($project, $pending, $kindLabel);
                $this->progressBroadcaster->dispatch((string) $project->id, null, 'bulk_approve_started');

                ActivationBulkApproveProposalsJob::dispatch(
                    (string) tenant('id'),
                    (string) $project->id,
                    $userId,
                    $kind?->value,
                );

                $message = "Aprovação em massa de {$pending} proposta(s) enfileirada. Acompanhe o progresso — a lista atualiza em tempo real.";

                if ($request->expectsJson()) {
                    return response()->json(array_merge(
                        [
                            'message' => $message,
                            'async' => true,
                        ],
                        $this->proposalWorkspaceJsonPayload($request, $project->fresh(), includeEntityDiscovery: true),
                    ));
                }

                return back()->with('success', $message);
            }

            $count = config('activation.defer_erp_commit', true)
                ? $this->approval->acceptApprovablePending((string) $project->id, $kind)
                : $this->approval->approvePending($project->id, $kind);
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['activation' => $exception->getMessage()]);
        }

        $message = config('activation.defer_erp_commit', true)
            ? "{$count} proposta(s) aceita(s)."
            : "{$count} proposta(s) aprovada(s).";

        if ($request->expectsJson()) {
            return response()->json(array_merge(
                ['message' => $message],
                $this->proposalWorkspaceJsonPayload($request, $project, includeEntityDiscovery: true),
            ));
        }

        return back()->with('success', $message);
    }

    public function approveProposal(Request $request, ActivationProposal $proposal): RedirectResponse|JsonResponse
    {
        $this->authorizeActivation('platform.activation.approve');
        $this->ensureActivationProjectMutable($proposal->project);

        try {
            $this->proposalBulkTask->assertNotRunning($proposal->project);

            if (config('activation.defer_erp_commit', true)) {
                $this->proposalDecisions->accept($proposal);
            } else {
                $this->approval->approve($proposal);
            }
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['activation' => $exception->getMessage()]);
        }

        $message = config('activation.defer_erp_commit', true) ? 'Proposta aceita.' : 'Proposta aprovada.';

        if ($request->expectsJson()) {
            return response()->json(array_merge(
                ['message' => $message],
                $this->proposalWorkspaceJsonPayload($request, $proposal->project),
            ));
        }

        return back()->with('success', $message);
    }

    public function rejectProposal(Request $request, ActivationProposal $proposal): RedirectResponse|JsonResponse
    {
        $this->authorizeActivation('platform.activation.approve');
        $this->ensureActivationProjectMutable($proposal->project);

        try {
            $this->proposalBulkTask->assertNotRunning($proposal->project);
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['activation' => $exception->getMessage()]);
        }

        if (config('activation.defer_erp_commit', true)) {
            $this->proposalDecisions->reject($proposal);
        } else {
            $this->approval->reject($proposal);
        }

        if ($request->expectsJson()) {
            return response()->json(array_merge(
                ['message' => 'Proposta rejeitada.'],
                $this->proposalWorkspaceJsonPayload($request, $proposal->project),
            ));
        }

        return back()->with('success', 'Proposta rejeitada.');
    }

    public function commitImport(Request $request, ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.approve');
        $this->ensureActivationProjectMutable($project);

        $tenantId = tenant('id');

        if (! is_string($tenantId) || $tenantId === '') {
            return back()->withErrors(['activation' => 'Tenant não inicializado.']);
        }

        try {
            app(ActivationLongRunningTaskCoordinator::class)->reconcile($project);
            $project->refresh();

            $this->proposalBulkTask->assertNotRunning($project);
            $this->importCommitTask->assertNotRunning($project);

            $total = $this->importCommit->countPendingImport($project);

            if ($total === 0) {
                throw new InvalidArgumentException(
                    'Nenhum registro aceito pendente de gravação. Aceite as propostas na etapa anterior.',
                );
            }

            $this->importCommitTask->start($project, $total);
            $this->progressBroadcaster->dispatch((string) $project->id, null, 'import_commit_started');

            ActivationImportCommitJob::dispatch($tenantId, (string) $project->id);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['activation' => $exception->getMessage()]);
        }

        return back()->with('success', 'Importação enfileirada. Acompanhe o progresso na barra — a tela atualiza em tempo real.');
    }

    public function dismissLongRunningTask(Request $request, ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.approve');
        $this->ensureActivationProjectMutable($project);

        try {
            $this->importCommitTask->dismiss($project);
            $this->progressBroadcaster->dispatch((string) $project->id, null, 'import_commit_dismissed');
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['activation' => $exception->getMessage()]);
        }

        return back()->with('success', 'Mensagem de progresso dispensada. Você pode continuar a jornada.');
    }

    public function confirmRental(ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.manage');

        $this->projects->confirmRental($project);

        return back()->with('success', 'Confirmação de locação registrada.');
    }

    public function runFiscalAnalysis(Request $request, ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.view');
        $this->ensureActivationProjectMutable($project);

        $tenantId = tenant('id');

        if (! is_string($tenantId) || $tenantId === '') {
            abort(500, 'Tenant não inicializado.');
        }

        $project->update(['fiscal_review_status' => ActivationFiscalReviewStatus::Scheduled]);

        ActivationPostCollectionAnalysisJob::dispatch(
            $tenantId,
            (string) $project->id,
            $request->user()?->getKey(),
            invokeFiscalAgent: ! app()->runningUnitTests(),
        );

        return back()->with('success', 'Diagnóstico (NCM + tributos + motor fiscal) iniciado. Os resultados aparecem aqui em instantes.');
    }

    public function dismissFile(Request $request, ActivationFile $file): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.upload');
        $project = $file->project;
        $this->ensureActivationProjectMutable($project);

        $this->fileDismissal->dismiss($file);

        return $this->redirectKeepingFileList($request, $project, 'Arquivo ignorado — não bloqueia a jornada.');
    }

    public function dismissAllErrors(
        Request $request,
        ActivationProject $project,
        ActivationProjectProgressBroadcaster $progressBroadcaster,
    ): RedirectResponse {
        $this->authorizeActivation('platform.activation.upload');
        $this->ensureActivationProjectMutable($project);

        $dismissed = $this->fileDismissal->dismissAllErrors($project);

        if ($dismissed > 0) {
            $progressBroadcaster->dispatch((string) $project->id, null, 'errors_dismissed');
        }

        return $this->redirectKeepingFileList(
            $request,
            $project,
            $dismissed > 0
                ? "{$dismissed} arquivo(s) com erro ignorado(s)."
                : 'Nenhum arquivo em erro para ignorar.',
        );
    }

    public function waiveFiscalReview(Request $request, ActivationProject $project): RedirectResponse
    {
        $this->authorizeActivation('platform.activation.manage');
        $this->ensureActivationProjectMutable($project);

        $userId = $request->user()?->getKey();

        if (! is_string($userId) || $userId === '') {
            abort(403);
        }

        $this->fiscalReview->waive($project, $userId);

        return back()->with('success', 'Revisão fiscal dispensada. Cadastros liberados para aprovação.');
    }

    /**
     * @return array<string, mixed>
     */
    private function proposalWorkspaceJsonPayload(
        Request $request,
        ActivationProject $project,
        bool $includeEntityDiscovery = false,
    ): array {
        $project->refresh();

        $proposalsPendingByKind = $this->projectIndex->pendingProposalsByKind((string) $project->id);
        $proposalPage = $this->projectIndex->paginatedPendingProposals($request, $project, $proposalsPendingByKind);
        $projectCounts = $this->projectIndex->projectCounts($project);
        $deleteEligibility = $this->projects->deleteEligibility($project);

        $payload = [
            'proposals' => $proposalPage['paginator'],
            'proposalsPendingByKind' => $proposalsPendingByKind,
            'proposalFilters' => [
                'kind' => $proposalPage['kind'],
                'page' => $proposalPage['page'],
                'per_page' => $proposalPage['per_page'],
            ],
            'selectedProject' => [
                'pending_proposals_count' => $projectCounts['pending_proposals_count'],
                'proposals_count' => $projectCounts['proposals_count'],
            ],
            'journey' => $this->journey->forProject($project),
            'fiscalGate' => $this->fiscalGate->summary($project),
            'longRunningTask' => $project->long_running_task,
        ];

        if ($includeEntityDiscovery) {
            $payload['entityDiscovery'] = $this->entityDiscovery->forProject($project);
        }

        return $payload;
    }

    private function resolveSelectedProjectId(Request $request): ?string
    {
        $fromRequest = $request->string('project')->toString() ?: null;

        if ($fromRequest !== null && $fromRequest !== '') {
            $this->rememberSelectedProject($request, $fromRequest);

            return $fromRequest;
        }

        $fromSession = $request->session()->get(self::SESSION_SELECTED_PROJECT);

        return is_string($fromSession) && $fromSession !== '' ? $fromSession : null;
    }

    private function rememberSelectedProject(Request $request, string $projectId): void
    {
        $request->session()->put(self::SESSION_SELECTED_PROJECT, $projectId);
    }

    private function redirectKeepingFileList(Request $request, ActivationProject $project, string $message): RedirectResponse
    {
        $query = array_filter([
            'project' => $project->id,
            'files_state' => $request->input('files_state'),
            'files_page' => $request->input('files_page'),
            'files_per_page' => $request->input('files_per_page'),
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        return redirect()
            ->route('platform.activation.index', $query)
            ->with('success', $message);
    }

    private function authorizeActivation(string $permission): void
    {
        $user = auth()->user();

        if ($user === null || ! PermissionChecker::userCan($user, $permission)) {
            abort(403);
        }
    }

    private function canActivation(string $permission): bool
    {
        $user = auth()->user();

        return $user !== null && PermissionChecker::userCan($user, $permission);
    }
}
