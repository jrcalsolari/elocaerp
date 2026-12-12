<?php

declare(strict_types=1);

namespace App\Ai\Tools\Activation;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ActivationProject;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetActivationCompanyProfileTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Perfil fiscal observado no XML (CRT, mix mercadoria/serviço, filiais) e insights estratégicos do lote.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'activation_project_id' => $schema->string()->description('UUID do projeto (opcional se a tela já tiver projeto em foco).'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('platform.activation.view')) {
            return $error;
        }

        $projectId = $request->has('activation_project_id')
            ? (string) $request->string('activation_project_id')
            : $this->context->activationProjectId();

        if ($projectId === null || $projectId === '') {
            return $this->json(['error' => 'Informe activation_project_id.']);
        }

        $project = ActivationProject::query()->find($projectId);

        if ($project === null) {
            return $this->json(['error' => 'Projeto não encontrado.']);
        }

        $report = $project->fiscal_analysis_report ?? [];

        return $this->json([
            'company_profile' => $report['company_profile'] ?? null,
            'strategic_insights' => $report['strategic_insights'] ?? null,
            'emission_dashboard' => $report['emission_dashboard'] ?? null,
        ]);
    }
}
