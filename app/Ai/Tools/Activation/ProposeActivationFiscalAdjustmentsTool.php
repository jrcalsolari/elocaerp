<?php

declare(strict_types=1);

namespace App\Ai\Tools\Activation;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\TaxGroupPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Services\Activation\ActivationFiscalProposalUpsertService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeActivationFiscalAdjustmentsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ActivationFiscalProposalUpsertService $upsert,
        private readonly TaxGroupPayloadValidator $validator,
    ) {}

    public function description(): Stringable|string
    {
        return 'Única escrita do agente fiscal do Implanter Agent: cria ou atualiza propostas tributárias (tax_group_create, tax_group_rules, product_tax_group, fiscal_finding). Não aplica no cadastro.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'proposals' => $schema->array()
                ->description('Lista de propostas a gravar no Implanter Agent')
                ->items($schema->object([
                    'kind' => $schema->string(),
                    'natural_key' => $schema->string(),
                    'payload' => $schema->object(),
                    'activation_file_id' => $schema->string()->nullable(),
                    'match_status' => $schema->string()->nullable(),
                ]))
                ->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('platform.activation.view')) {
            return $error;
        }

        $projectId = $this->context->activationProjectId();

        if ($projectId === null) {
            return $this->json(['error' => 'Projeto do Implanter Agent não definido no contexto.']);
        }

        $rows = $request->array('proposals');

        if ($rows === []) {
            return $this->json(['error' => 'Informe ao menos uma proposta.']);
        }

        $created = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $kind = ActivationProposalKind::tryFrom((string) ($row['kind'] ?? ''));

            if ($kind === null) {
                continue;
            }

            $naturalKey = trim((string) ($row['natural_key'] ?? ''));

            if ($naturalKey === '') {
                continue;
            }

            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];

            $validationError = $this->validatePayload($kind, $payload);

            if ($validationError !== null) {
                $created[] = [
                    'natural_key' => $naturalKey,
                    'status' => 'rejected',
                    'error' => $validationError,
                ];

                continue;
            }

            $match = ActivationProposalMatchStatus::tryFrom((string) ($row['match_status'] ?? 'new'))
                ?? ActivationProposalMatchStatus::New;

            $proposal = $this->upsert->upsert(
                $projectId,
                $kind,
                $naturalKey,
                $payload,
                isset($row['activation_file_id']) ? (string) $row['activation_file_id'] : null,
                null,
                $match,
            );

            $created[] = [
                'id' => $proposal->id,
                'natural_key' => $naturalKey,
                'kind' => $kind->value,
                'status' => 'saved',
            ];
        }

        return $this->json([
            'activation_project_id' => $projectId,
            'results' => $created,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validatePayload(ActivationProposalKind $kind, array $payload): ?string
    {
        return match ($kind) {
            ActivationProposalKind::TaxGroupCreate => $this->validator->validateForCreate($payload)['valid']
                ? null
                : implode(' ', $this->validator->validateForCreate($payload)['errors']),
            ActivationProposalKind::TaxGroupRules => $this->validator->validateForUpdate(
                array_merge(['tax_group_id' => $payload['tax_group_id'] ?? null], $payload)
            )['valid']
                ? null
                : implode(' ', $this->validator->validateForUpdate(
                    array_merge(['tax_group_id' => $payload['tax_group_id'] ?? null], $payload)
                )['errors']),
            ActivationProposalKind::ProductTaxGroup => $this->validateProductLink($payload),
            ActivationProposalKind::FiscalFinding => isset($payload['finding_id']) ? null : 'finding_id obrigatório',
            default => 'Kind não permitido nesta tool',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateProductLink(array $payload): ?string
    {
        $productId = (string) ($payload['product_id'] ?? '');
        $taxGroupId = (string) ($payload['default_tax_group_id'] ?? '');

        if ($productId === '' || $taxGroupId === '') {
            return 'product_id e default_tax_group_id são obrigatórios.';
        }

        if (! Product::query()->whereKey($productId)->exists()) {
            return 'Produto inexistente.';
        }

        if (! TaxGroup::query()->whereKey($taxGroupId)->exists()) {
            return 'Grupo tributário inexistente.';
        }

        return null;
    }
}
