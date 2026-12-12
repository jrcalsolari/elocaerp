<?php

declare(strict_types=1);

namespace App\Ai\Tools\Activation;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Product;
use App\Models\TaxGroup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetActivationFiscalAnalysisTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Relatório fiscal do Implanter Agent: última análise determinística, findings, grupos e produtos relacionados (somente leitura).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'activation_project_id' => $schema->string()->description('UUID do projeto de implantação (opcional se a tela já tiver um projeto em foco).'),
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

        $fiscalKinds = [
            ActivationProposalKind::TaxGroupCreate->value,
            ActivationProposalKind::TaxGroupRules->value,
            ActivationProposalKind::ProductTaxGroup->value,
            ActivationProposalKind::FiscalFinding->value,
        ];

        $pendingFiscal = ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->whereIn('kind', $fiscalKinds)
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        $taxGroups = TaxGroup::query()
            ->where('active', true)
            ->orderBy('name')
            ->limit(40)
            ->get(['id', 'name', 'is_default'])
            ->map(fn (TaxGroup $group) => $group->only(['id', 'name', 'is_default']))
            ->values()
            ->all();

        $productsMissingGroup = Product::query()
            ->whereNull('default_tax_group_id')
            ->where('sale_enabled', true)
            ->limit(25)
            ->get(['id', 'name'])
            ->map(fn (Product $product) => $product->only(['id', 'name']))
            ->values()
            ->all();

        return $this->json([
            'activation_project_id' => $projectId,
            'fiscal_analysis_report' => $report,
            'pending_fiscal_proposals' => $pendingFiscal,
            'tax_groups' => $taxGroups,
            'products_missing_tax_group' => $productsMissingGroup,
        ]);
    }
}
