<?php

declare(strict_types=1);

namespace App\Ai\Tools\Activation;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationProjectAdvisorService;
use App\Services\Activation\ActivationProjectInsightsService;
use App\Services\Activation\ActivationReadinessService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetActivationProjectSnapshotTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ActivationProjectInsightsService $insights,
        private readonly ActivationReadinessService $readiness,
        private readonly ActivationProjectAdvisorService $advisor,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna diagnóstico do projeto de ativação: arquivos, insights, checklist de prontidão e recomendações (somente leitura).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('platform.activation.view')) {
            return $error;
        }

        if ($request->boolean('list_projects')) {
            return $this->json($this->listProjects());
        }

        $projectId = $request->has('activation_project_id')
            ? (string) $request->string('activation_project_id')
            : $this->context->activationProjectId();

        if ($projectId === null || $projectId === '') {
            return $this->json([
                'activation_project_id' => null,
                'projects' => $this->listProjects()['projects'],
                'hint' => 'Selecione um projeto na tela ou informe activation_project_id.',
            ]);
        }

        $project = ActivationProject::query()->find($projectId);

        if ($project === null) {
            return $this->json(['error' => 'Projeto de ativação não encontrado.', 'activation_project_id' => $projectId]);
        }

        $pendingByKind = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->selectRaw('kind, count(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind')
            ->all();

        return $this->json([
            'activation_project_id' => $project->id,
            'project' => [
                'name' => $project->name,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'rental_confirmed' => $project->rental_confirmed,
            ],
            'insights' => $this->insights->forProject($project),
            'readiness' => $this->readiness->checklist($project),
            'advisor' => $this->advisor->recommendations($project),
            'proposals_pending_by_kind' => $pendingByKind,
            'mvp_scope' => [
                'supported' => ['NF-e modelo 55', 'NFC-e modelo 65'],
                'deferred' => ['NFS-e', 'CT-e', 'MDF-e', 'EFD', 'eSocial'],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function listProjects(): array
    {
        $projects = ActivationProject::query()
            ->withCount(['files', 'proposals'])
            ->latest()
            ->limit(25)
            ->get()
            ->map(fn (ActivationProject $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'status' => $project->status->value,
                'files_count' => $project->files_count,
                'proposals_count' => $project->proposals_count,
            ])
            ->all();

        return ['projects' => $projects];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'activation_project_id' => $schema->string()->description('UUID do projeto em foco na tela.'),
            'list_projects' => $schema->boolean()->description('Quando true, lista projetos recentes em vez do snapshot.'),
        ];
    }
}
