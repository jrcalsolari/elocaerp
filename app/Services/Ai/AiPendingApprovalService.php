<?php

namespace App\Services\Ai;

use App\Ai\Capabilities\Integration\AgentProposal;
use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\AutomationStudioPayload;
use App\Ai\Support\BranchPayloadValidator;
use App\Ai\Support\ContractTemplatePayloadValidator;
use App\Ai\Support\ConversationEntityStore;
use App\Ai\Support\FiscalInterstateRatePayloadValidator;
use App\Ai\Support\NcmPayloadValidator;
use App\Ai\Support\OperationNaturePayloadValidator;
use App\Ai\Support\PartnerPayloadValidator;
use App\Ai\Support\PriceTablePayloadValidator;
use App\Ai\Support\ProductPayloadValidator;
use App\Ai\Support\ScreenActions\ScreenActionApprovalPreview;
use App\Ai\Support\ScreenApprovalExecutor;
use App\Ai\Support\ServiceActivityPayloadValidator;
use App\Ai\Support\ServicePayloadValidator;
use App\Ai\Support\TaxGroupPayloadValidator;
use App\Ai\Support\WarehousePayloadValidator;
use App\Ai\Tools\Cockpit\ImportUploadedFileTool;
use App\Ai\Tools\FinancialTitles\SettleFinancialTitleTool;
use App\Enums\FinancialTitleType;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ProductLabel;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Models\Warehouse;
use App\Services\Partner\PartnerService;
use App\Support\ProductLabels\ProductLabelDesignPreview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Responses\AgentResponse;

class AiPendingApprovalService
{
    public function __construct(
        private readonly PartnerPayloadValidator $payloadValidator,
        private readonly ProductPayloadValidator $productPayloadValidator,
        private readonly ServicePayloadValidator $servicePayloadValidator,
        private readonly ServiceActivityPayloadValidator $serviceActivityPayloadValidator,
        private readonly PriceTablePayloadValidator $priceTablePayloadValidator,
        private readonly BranchPayloadValidator $branchPayloadValidator,
        private readonly WarehousePayloadValidator $warehousePayloadValidator,
        private readonly TaxGroupPayloadValidator $taxGroupPayloadValidator,
        private readonly NcmPayloadValidator $ncmPayloadValidator,
        private readonly OperationNaturePayloadValidator $operationNaturePayloadValidator,
        private readonly FiscalInterstateRatePayloadValidator $interstateRatePayloadValidator,
        private readonly ContractTemplatePayloadValidator $contractTemplatePayloadValidator,
        private readonly ConversationEntityStore $entityStore,
        private readonly PartnerService $partnerService,
        private readonly ScreenApprovalExecutor $approvalExecutor,
    ) {}

    /**
     * @param  Collection<int, PendingApproval>|array<int, PendingApproval|array<string, mixed>>  $approvals
     * @return array<int, array<string, mixed>>
     */
    public function enrichPendingApprovals(
        Collection|array $approvals,
        ?array $conversationContext,
        ?AiAssistantContext $context = null,
        ?string $agentKey = null,
    ): array {
        return collect($approvals)
            ->map(fn ($approval) => is_array($approval) ? $approval : $approval->toArray())
            ->map(fn (array $approval) => $this->normalizeApproval($approval, $conversationContext))
            ->map(function (array $approval) use ($context, $agentKey) {
                $approval['agent_key'] = $agentKey ?? $approval['agent_key'] ?? $context?->screenAgentKey();
                $tool = (string) ($approval['tool'] ?? '');
                $arguments = is_array($approval['arguments'] ?? null) ? $approval['arguments'] : [];

                $screenAction = app(ScreenActionApprovalPreview::class);

                if ($screenAction->handles($tool)) {
                    return [
                        ...$approval,
                        'preview' => $screenAction->rows($arguments, $context),
                        ...$screenAction->meta($arguments, $context),
                    ];
                }

                return [
                    ...$approval,
                    'preview' => $this->automationStudioPreview($tool, $arguments)
                        ?? $this->productLabelDesignPreview($tool, $arguments, $context)
                        ?? $this->settlementPreview($tool, $arguments)
                        ?? $this->entityApprovalPreview($approval, $context)
                        ?? $this->agentProposalPreview($tool, $arguments)
                        ?? $this->buildApprovalPreview($tool, $arguments, $context),
                    ...$this->entityApprovalUiMeta($approval, $context) ?? $this->approvalUiMeta($tool),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{text: string, actions: array<string, mixed>, metadata: array<string, mixed>, pending: array<int, array<string, mixed>>}
     */
    public function resolveFromAgentResponse(
        AgentResponse $response,
        ?array $conversationContext,
        ?AiAssistantContext $context = null,
    ): array {
        if (! $response->hasPendingApprovals()) {
            return [
                'text' => trim($response->text) ?: 'Pronto.',
                'actions' => [],
                'metadata' => [],
                'pending' => [],
            ];
        }

        $pending = $this->enrichPendingApprovals($response->pendingApprovals, $conversationContext, $context);

        return [
            'text' => $pending[0]['message'] ?? 'Revise os dados e confirme para continuar.',
            'actions' => [
                'requires_confirmation' => true,
                'pending_approvals' => $pending,
            ],
            'metadata' => [
                'preview' => $pending[0]['preview'] ?? null,
                'confirmation_only' => true,
            ],
            'pending' => $pending,
        ];
    }

    /**
     * Cartão da baixa: quem paga, qual título, quanto, quando, como e em qual conta — não só a descrição.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, array{label: string, value: mixed, source: string}>|null
     */
    private function settlementPreview(string $tool, array $arguments): ?array
    {
        if (! in_array($tool, ['SettleFinancialTitleTool', 'settle_financial_title'], true)) {
            return null;
        }

        $title = filled($arguments['financial_title_id'] ?? null)
            ? FinancialTitle::query()->with('partner')->find($arguments['financial_title_id'])
            : null;

        if ($title === null && filled($arguments['description'] ?? null)) {
            $matches = FinancialTitle::query()->with('partner')
                ->where('description', 'like', '%'.addcslashes((string) $arguments['description'], '%_\\').'%')
                ->limit(2)->get();
            $title = $matches->count() === 1 ? $matches->first() : null;
        }

        $remaining = $title ? max(0, (float) $title->amount - (float) $title->paid_amount) : null;
        $amount = isset($arguments['amount']) ? (float) $arguments['amount'] : $remaining;
        $methodId = SettleFinancialTitleTool::resolvePaymentMethodId((string) ($arguments['payment_method_id'] ?? ''));
        $settledAt = filled($arguments['settled_at'] ?? null) ? Carbon::parse($arguments['settled_at']) : now();
        $account = filled($arguments['financial_account_id'] ?? null) ? FinancialAccount::query()->find($arguments['financial_account_id']) : null;
        $money = static fn (?float $value): ?string => $value === null ? null : 'R$ '.number_format($value, 2, ',', '.');

        return array_values(array_filter([
            ['label' => $title?->type === FinancialTitleType::Payable ? 'Fornecedor' : 'Cliente', 'value' => $title?->partner?->name, 'source' => 'IA'],
            ['label' => 'Título', 'value' => $title ? $title->description.($title->due_date ? ' · vence '.$title->due_date->format('d/m/Y') : '') : ($arguments['description'] ?? null), 'source' => 'IA'],
            ['label' => 'Valor da baixa', 'value' => $money($amount), 'source' => 'IA'],
            ['label' => 'Data', 'value' => $settledAt->format('d/m/Y'), 'source' => 'IA'],
            ['label' => 'Forma de pagamento', 'value' => $methodId ? PaymentMethod::query()->whereKey($methodId)->value('name') : ($arguments['payment_method_id'] ?? null), 'source' => 'IA'],
            ['label' => 'Conta', 'value' => $account?->name, 'source' => 'IA'],
        ], static fn (array $row): bool => filled($row['value'])));
    }

    /**
     * Cartão do designer de etiquetas: cada operação vira uma frase, não o JSON enviado pelo modelo.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, array{label: string, value: mixed, source: string}>|null
     */
    private function productLabelDesignPreview(string $tool, array $arguments, ?AiAssistantContext $context): ?array
    {
        if ($tool !== 'UpdateProductLabelDesignTool') {
            return null;
        }

        $labelId = collect([
            $arguments['label_id'] ?? null,
            $arguments['product_label_id'] ?? null,
            $context?->context['product_label_id'] ?? null,
            $context?->entity('product_label')['id'] ?? null,
        ])->first(fn ($candidate): bool => is_string($candidate) && Str::isUuid($candidate));
        $currentDesign = $context?->context['current_design'] ?? null;

        return ProductLabelDesignPreview::rows(
            $arguments,
            $labelId ? ProductLabel::query()->find($labelId) : null,
            is_array($currentDesign) ? $currentDesign : null,
        );
    }

    /**
     * Cartão em português para cargos e fluxos criados pelo estúdio de automações.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, array{label: string, value: mixed, source: string}>|null
     */
    private function automationStudioPreview(string $tool, array $arguments): ?array
    {
        if (! in_array($tool, ['CreateAutomationAgentTool', 'CreateAutomationFlowTool', 'UpdateAutomationFlowTool'], true)) {
            return null;
        }

        return AutomationStudioPayload::previewRows($tool, $arguments);
    }

    /**
     * Prévia legível da proposta de agente (no lugar do JSON enviado pelo modelo).
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, array{label: string, value: mixed, source: string}>|null
     */
    private function agentProposalPreview(string $tool, array $arguments): ?array
    {
        if ($tool !== 'ApplyAgentProposalTool') {
            return null;
        }

        $decoded = json_decode((string) ($arguments['proposal'] ?? ''), true);
        $proposal = is_array($decoded) ? AgentProposal::normalize($decoded) : null;

        if (! is_array($proposal)) {
            return [['label' => 'Proposta', 'value' => is_string($proposal) ? $proposal : 'inválida', 'source' => 'copiloto']];
        }

        $trigger = $proposal['flow']['kind'] === 'once'
            ? 'Uma vez, logo após confirmar'
            : collect($proposal['flow']['trigger'])->map(fn ($value, $key) => $key.': '.(is_array($value) ? implode(', ', $value) : $value))->implode(' · ');

        return [
            ['label' => 'Agente', 'value' => $proposal['agent']['name'].($proposal['mode'] === 'reuse' ? ' (já existe na Central)' : ' (novo)'), 'source' => 'copiloto'],
            ['label' => 'Autonomia', 'value' => $proposal['agent']['autonomy_label'], 'source' => 'copiloto'],
            ['label' => 'Fluxo', 'value' => $proposal['flow']['name'], 'source' => 'copiloto'],
            ['label' => 'Quando roda', 'value' => $trigger, 'source' => 'copiloto'],
            ['label' => 'Faz', 'value' => $proposal['classification_label'], 'source' => 'copiloto'],
        ];
    }

    /**
     * Prévia do cartão para as tools genéricas do copiloto de tela: rótulos do catálogo, nome do registro
     * alterado e nome dos relacionados no lugar dos ids.
     *
     * @param  array<string, mixed>  $approval
     * @return array<int, array{label: string, value: mixed, source: string}>|null
     */
    private function entityApprovalPreview(array $approval, ?AiAssistantContext $context): ?array
    {
        $tool = (string) ($approval['tool'] ?? '');
        $agentKey = $approval['agent_key'] ?? null;
        $catalog = app(EntitySpecCatalog::class);

        if (! str_ends_with($tool, 'EntityRecordTool') || ! is_string($agentKey) || ! $catalog->has($agentKey)) {
            return null;
        }

        $spec = $catalog->get($agentKey);
        $arguments = is_array($approval['arguments'] ?? null) ? $approval['arguments'] : [];
        $payload = is_array($arguments['payload'] ?? null) ? $arguments['payload'] : [];
        $rows = [];

        if ($tool !== 'CreateEntityRecordTool') {
            $id = (string) ($arguments['id'] ?? '');
            $record = Str::isUuid($id) ? $spec->query()->find($id) : null;
            $rows[] = [
                'label' => ucfirst($spec->entityLabel),
                'value' => $record?->getAttribute($spec->displayColumn) ?? 'não encontrado',
                'source' => 'cadastro',
            ];
        }

        foreach (collect($payload)->only(array_keys($spec->fields)) as $field => $value) {
            if (isset($spec->relations[$field]) && is_string($value) && $value !== '') {
                $relation = $spec->relations[$field];
                $value = ($relation['model'])::query()->find($value)?->getAttribute($relation['display'] ?? 'name') ?? $value;
            }

            $rows[] = [
                'label' => $spec->fieldLabel((string) $field),
                'value' => is_bool($value) ? ($value ? 'Sim' : 'Não') : (is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value),
                'source' => 'usuário',
            ];
        }

        return $rows;
    }

    /**
     * Rótulos do cartão para as tools genéricas do copiloto de tela, a partir do catálogo de entidades.
     *
     * @param  array<string, mixed>  $approval
     * @return array{action_label: string, confirm_label: string, message: string}|null
     */
    private function entityApprovalUiMeta(array $approval, ?AiAssistantContext $context): ?array
    {
        $tool = (string) ($approval['tool'] ?? '');
        $agentKey = $approval['agent_key'] ?? null;
        $catalog = app(EntitySpecCatalog::class);

        if (! str_ends_with($tool, 'EntityRecordTool') || ! is_string($agentKey) || ! $catalog->has($agentKey)) {
            return null;
        }

        $entity = $catalog->get($agentKey)->entityLabel;

        return match ($tool) {
            'CreateEntityRecordTool' => ['action_label' => "Cadastrar {$entity}", 'confirm_label' => 'Cadastrar', 'message' => 'Revise os dados abaixo e confirme o cadastro.'],
            'UpdateEntityRecordTool' => ['action_label' => "Alterar {$entity}", 'confirm_label' => 'Salvar', 'message' => 'Revise as alterações abaixo e confirme.'],
            'DeleteEntityRecordTool' => ['action_label' => "Excluir {$entity}", 'confirm_label' => 'Excluir', 'message' => 'Confirme a exclusão ou cancele para manter o cadastro.'],
            default => null,
        };
    }

    /**
     * @return array{action_label: string, confirm_label: string, message: string}
     */
    public function approvalUiMeta(string $tool): array
    {
        return match ($this->normalizeToolName($tool)) {
            'ApplyAgentProposalTool' => [
                'action_label' => 'Criar na Central de Agentes',
                'confirm_label' => 'Criar desligado',
                'message' => 'O agente e o fluxo nascem desligados (execução única roda uma vez agora). Você liga ou ajusta na Central quando quiser.',
            ],
            'BillRentalCycleTool' => [
                'action_label' => 'Faturar ciclo de locação',
                'confirm_label' => 'Faturar',
                'message' => 'O título a receber será gerado pelo mesmo processo da tela de faturamento. Confirme ou cancele.',
            ],
            'MergePartnersTool' => [
                'action_label' => 'Mesclar cadastros duplicados',
                'confirm_label' => 'Mesclar',
                'message' => 'O cadastro duplicado ficará marcado como mesclado no principal. Confirme ou cancele.',
            ],
            'import_uploaded_file' => [
                'action_label' => 'Importar planilha',
                'confirm_label' => 'Importar',
                'message' => 'Revise a prévia da importação. Confirme para gravar os registros ou cancele.',
            ],
            'create_partner' => [
                'action_label' => 'Cadastrar parceiro',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o cadastro abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_partner' => [
                'action_label' => 'Alterar parceiro',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_partner' => [
                'action_label' => 'Excluir parceiro',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_product' => [
                'action_label' => 'Cadastrar produto',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o cadastro abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_product' => [
                'action_label' => 'Alterar produto',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_product' => [
                'action_label' => 'Excluir produto',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_service' => [
                'action_label' => 'Cadastrar serviço',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o cadastro abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_service' => [
                'action_label' => 'Alterar serviço',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_service' => [
                'action_label' => 'Excluir serviço',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_service_activity' => [
                'action_label' => 'Cadastrar atividade',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o cadastro abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_service_activity' => [
                'action_label' => 'Alterar atividade',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_service_activity' => [
                'action_label' => 'Excluir atividade',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_product_unit' => [
                'action_label' => 'Excluir unidade',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_lookup' => [
                'action_label' => 'Excluir registro',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_price_table' => [
                'action_label' => 'Criar tabela de preço',
                'confirm_label' => 'Criar',
                'message' => 'Revise a tabela abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_price_table' => [
                'action_label' => 'Alterar tabela de preço',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'upsert_price_table_items' => [
                'action_label' => 'Alterar preços',
                'confirm_label' => 'Salvar preços',
                'message' => 'Revise os preços abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_price_table' => [
                'action_label' => 'Excluir tabela',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_branch' => [
                'action_label' => 'Cadastrar filial',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o cadastro abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_branch' => [
                'action_label' => 'Alterar filial',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_branch' => [
                'action_label' => 'Excluir filial',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_warehouse' => [
                'action_label' => 'Cadastrar depósito',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o cadastro abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_warehouse' => [
                'action_label' => 'Alterar depósito',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_warehouse' => [
                'action_label' => 'Excluir depósito',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_chart_of_account' => [
                'action_label' => 'Excluir conta contábil',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_payment_method' => [
                'action_label' => 'Excluir forma de pagamento',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_financial_account' => [
                'action_label' => 'Excluir conta financeira',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_pdv_register' => [
                'action_label' => 'Excluir caixa PDV',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_pdv_scale' => [
                'action_label' => 'Excluir balança',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_pdv_scale_channel' => [
                'action_label' => 'Remover canal',
                'confirm_label' => 'Remover',
                'message' => 'Confirme a remoção do canal abaixo ou cancele.',
            ],
            'delete_status_definition' => [
                'action_label' => 'Excluir situação',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'delete_custom_field' => [
                'action_label' => 'Excluir campo extra',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'update_pdv_settings' => [
                'action_label' => 'Salvar configurações PDV',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as configurações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'set_form_required_field' => [
                'action_label' => 'Alterar campo obrigatório',
                'confirm_label' => 'Salvar',
                'message' => 'Revise a alteração abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'create_tax_group' => [
                'action_label' => 'Cadastrar tributação',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise a tributação abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_tax_group' => [
                'action_label' => 'Alterar tributação',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_tax_group_rules' => [
                'action_label' => 'Alterar regras tributárias',
                'confirm_label' => 'Salvar regras',
                'message' => 'Revise as regras abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_tax_group' => [
                'action_label' => 'Excluir tributação',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_ncm' => [
                'action_label' => 'Cadastrar NCM',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o NCM abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_ncm' => [
                'action_label' => 'Alterar NCM',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_ncm' => [
                'action_label' => 'Excluir NCM',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'sync_ncms' => [
                'action_label' => 'Sincronizar NCMs',
                'confirm_label' => 'Sincronizar',
                'message' => 'Confirme para sincronizar o catálogo NCM com a BrasilAPI.',
            ],
            'create_operation_nature' => [
                'action_label' => 'Cadastrar natureza',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise a natureza abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_operation_nature' => [
                'action_label' => 'Alterar natureza',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_operation_nature' => [
                'action_label' => 'Excluir natureza',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            'create_interstate_rate' => [
                'action_label' => 'Cadastrar alíquota interestadual',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise a alíquota abaixo (catálogo central). Confirme para gravar ou cancele.',
            ],
            'update_interstate_rate' => [
                'action_label' => 'Alterar alíquota interestadual',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo (catálogo central). Confirme para gravar ou cancele.',
            ],
            'delete_interstate_rate' => [
                'action_label' => 'Excluir alíquota interestadual',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo (catálogo central) ou cancele.',
            ],
            'sync_interstate_rates' => [
                'action_label' => 'Sincronizar alíquotas',
                'confirm_label' => 'Sincronizar',
                'message' => 'Confirme para sincronizar alíquotas ICMS interestaduais no catálogo central.',
            ],
            'create_contract_template' => [
                'action_label' => 'Cadastrar modelo de contrato',
                'confirm_label' => 'Cadastrar',
                'message' => 'Revise o modelo abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'update_contract_template' => [
                'action_label' => 'Alterar modelo de contrato',
                'confirm_label' => 'Salvar',
                'message' => 'Revise as alterações abaixo. Confirme para gravar ou cancele para voltar.',
            ],
            'delete_contract_template' => [
                'action_label' => 'Excluir modelo de contrato',
                'confirm_label' => 'Excluir',
                'message' => 'Confirme a exclusão abaixo ou cancele para manter o cadastro.',
            ],
            default => [
                'action_label' => 'Confirmar ação',
                'confirm_label' => 'Confirmar',
                'message' => 'Revise os dados abaixo e confirme para continuar.',
            ],
        };
    }

    public function normalizeToolName(string $tool): string
    {
        return $this->approvalExecutor->normalizeToolName($tool);
    }

    public function isPartnerMutationTool(string $tool): bool
    {
        return in_array($this->normalizeToolName($tool), ['create_partner', 'update_partner', 'delete_partner'], true);
    }

    public function isMutationTool(string $tool): bool
    {
        return $this->approvalExecutor->isMutationTool($tool);
    }

    /**
     * @param  array<string, mixed>  $approval
     * @param  array<string, mixed>|null  $conversationContext
     * @return array<string, mixed>
     */
    public function normalizeApproval(array $approval, ?array $conversationContext): array
    {
        $tool = $this->normalizeToolName((string) ($approval['tool'] ?? ''));

        if (! $this->isMutationTool((string) ($approval['tool'] ?? ''))) {
            return $approval;
        }

        $arguments = is_array($approval['arguments'] ?? null) ? $approval['arguments'] : [];

        $arguments = match ($tool) {
            'create_partner', 'update_partner', 'delete_partner' => $this->entityStore->fillPartnerIdInArguments($conversationContext, $arguments),
            'update_product', 'delete_product' => $this->entityStore->fillProductIdInArguments($conversationContext, $arguments),
            'update_service', 'delete_service' => $this->entityStore->fillServiceIdInArguments($conversationContext, $arguments),
            'update_service_activity', 'delete_service_activity' => $this->entityStore->fillServiceActivityIdInArguments($conversationContext, $arguments),
            'update_price_table', 'upsert_price_table_items', 'delete_price_table' => $this->entityStore->fillPriceTableIdInArguments($conversationContext, $arguments),
            'update_branch', 'delete_branch' => $this->entityStore->fillBranchIdInArguments($conversationContext, $arguments),
            'update_warehouse', 'delete_warehouse' => $this->entityStore->fillWarehouseIdInArguments($conversationContext, $arguments),
            'delete_chart_of_account' => $this->entityStore->fillChartOfAccountIdInArguments($conversationContext, $arguments),
            'delete_payment_method' => $this->entityStore->fillPaymentMethodIdInArguments($conversationContext, $arguments),
            'delete_financial_account' => $this->entityStore->fillFinancialAccountIdInArguments($conversationContext, $arguments),
            'update_tax_group', 'update_tax_group_rules', 'delete_tax_group' => $this->entityStore->fillTaxGroupIdInArguments($conversationContext, $arguments),
            'update_ncm', 'delete_ncm' => $this->entityStore->fillNcmIdInArguments($conversationContext, $arguments),
            'update_operation_nature', 'delete_operation_nature' => $this->entityStore->fillOperationNatureIdInArguments($conversationContext, $arguments),
            'update_interstate_rate', 'delete_interstate_rate' => $this->entityStore->fillInterstateRateIdInArguments($conversationContext, $arguments),
            'update_contract_template', 'delete_contract_template' => $this->entityStore->fillContractTemplateIdInArguments($conversationContext, $arguments),
            default => $arguments,
        };

        $approval['arguments'] = $arguments;

        return $approval;
    }

    /**
     * Prévia das correções preparadas pelo Auditar: nomes e valores lidos do banco, nunca do modelo.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    private function correctionPreview(string $tool, array $arguments): array
    {
        if ($tool === 'BillRentalCycleTool') {
            $cycle = DB::table('billing_cycles')
                ->join('commercial_documents', 'commercial_documents.id', '=', 'billing_cycles.commercial_document_id')
                ->where('billing_cycles.id', (string) ($arguments['billing_cycle_id'] ?? ''))
                ->first(['commercial_documents.number', 'billing_cycles.cycle_number', 'billing_cycles.period_start', 'billing_cycles.period_end', 'billing_cycles.amount', 'billing_cycles.due_date']);

            return $cycle === null ? [['label' => 'Ciclo', 'value' => 'não encontrado', 'source' => 'sistema']] : [
                ['label' => 'Locação', 'value' => $cycle->number, 'source' => 'sistema'],
                ['label' => 'Ciclo', 'value' => "{$cycle->cycle_number} (".date('d/m/Y', strtotime((string) $cycle->period_start)).' a '.date('d/m/Y', strtotime((string) $cycle->period_end)).')', 'source' => 'sistema'],
                ['label' => 'Valor', 'value' => 'R$ '.number_format((float) $cycle->amount, 2, ',', '.'), 'source' => 'sistema'],
                ['label' => 'Vencimento', 'value' => date('d/m/Y', strtotime((string) $cycle->due_date)), 'source' => 'sistema'],
            ];
        }

        $names = DB::table('partners')
            ->whereIn('id', array_filter([(string) ($arguments['target_partner_id'] ?? ''), (string) ($arguments['duplicate_partner_id'] ?? '')]))
            ->pluck('name', 'id');

        return [
            ['label' => 'Permanece', 'value' => $names[$arguments['target_partner_id'] ?? ''] ?? 'não encontrado', 'source' => 'sistema'],
            ['label' => 'Será mesclado', 'value' => $names[$arguments['duplicate_partner_id'] ?? ''] ?? 'não encontrado', 'source' => 'sistema'],
        ];
    }

    /**
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    public function buildApprovalPreview(string $tool, array $arguments, ?AiAssistantContext $context = null): array
    {
        $payload = $this->resolveApprovalPayload($arguments);
        $sources = $arguments['field_sources'] ?? [];
        $normalizedTool = $this->normalizeToolName($tool);

        if ($normalizedTool === 'BillRentalCycleTool' || $normalizedTool === 'MergePartnersTool') {
            return $this->correctionPreview($normalizedTool, $arguments);
        }

        if ($normalizedTool === 'import_uploaded_file') {
            return app(ImportUploadedFileTool::class, ['context' => $context ?? new AiAssistantContext])->previewRows($arguments);
        }

        if ($payload === [] && in_array($normalizedTool, ['sync_ncms', 'sync_interstate_rates'], true)) {
            return [
                ['label' => 'Ação', 'value' => $normalizedTool === 'sync_ncms'
                    ? 'Sincronizar catálogo NCM com BrasilAPI'
                    : 'Sincronizar alíquotas ICMS interestaduais (catálogo central)', 'source' => 'sistema'],
            ];
        }

        if ($payload === [] && $normalizedTool === 'upsert_price_table_items' && is_array($arguments['items'] ?? null)) {
            $payload = ['items' => $arguments['items']];
        }

        if ($payload === []) {
            if ($normalizedTool === 'update_tax_group_rules') {
                $rows = $this->taxGroupPayloadValidator->previewRulesApproval(
                    [],
                    is_string($arguments['tax_group_id'] ?? null) ? $arguments['tax_group_id'] : null,
                );
                $taxGroupRow = $this->taxGroupContextPreviewRow($arguments);

                if ($taxGroupRow !== [] && ($rows === [] || ($rows[0]['label'] ?? null) !== 'Grupo tributário')) {
                    array_unshift($rows, $taxGroupRow);
                }

                if ($rows !== []) {
                    return $rows;
                }
            }

            $partnerRow = $this->partnerContextPreviewRow($arguments);

            return $partnerRow !== [] ? [$partnerRow] : [];
        }

        $rows = match ($normalizedTool) {
            'create_product', 'update_product' => $this->productPayloadValidator->previewRows($payload),
            'create_service', 'update_service' => $this->servicePayloadValidator->previewRows($payload),
            'create_service_activity', 'update_service_activity' => $this->serviceActivityPayloadValidator->previewRows($payload),
            'create_price_table', 'update_price_table', 'upsert_price_table_items' => $this->priceTablePayloadValidator->previewRows($payload),
            'create_branch', 'update_branch' => $this->branchPayloadValidator->previewRows($payload),
            'create_warehouse', 'update_warehouse' => $this->warehousePayloadValidator->previewRows($payload),
            'create_tax_group', 'update_tax_group' => $this->taxGroupPayloadValidator->previewRows($payload),
            'update_tax_group_rules' => $this->taxGroupPayloadValidator->previewRulesApproval(
                $payload,
                is_string($arguments['tax_group_id'] ?? null) ? $arguments['tax_group_id'] : null,
            ),
            'create_ncm', 'update_ncm' => $this->ncmPayloadValidator->previewRows($payload),
            'create_operation_nature', 'update_operation_nature' => $this->operationNaturePayloadValidator->previewRows($payload),
            'create_interstate_rate', 'update_interstate_rate' => $this->interstateRatePayloadValidator->previewRows($payload),
            'create_contract_template', 'update_contract_template' => $this->contractTemplatePayloadValidator->previewRows($payload),
            'create_partner', 'update_partner', 'delete_partner' => $this->payloadValidator->previewRows(
                $payload,
                $context?->partnerRole,
                is_array($sources) ? $sources : [],
            ),
            default => $this->genericPreviewRows($payload),
        };

        $partnerRow = $this->partnerContextPreviewRow($arguments);

        if ($partnerRow !== [] && ($rows === [] || ($rows[0]['label'] ?? null) !== 'Parceiro')) {
            array_unshift($rows, $partnerRow);
        }

        if (in_array($normalizedTool, ['update_product', 'delete_product'], true)) {
            $productRow = $this->productContextPreviewRow($arguments);

            if ($productRow !== []) {
                array_unshift($rows, $productRow);
            }
        }

        if (in_array($normalizedTool, ['update_service', 'delete_service'], true)) {
            $serviceRow = $this->serviceContextPreviewRow($arguments);

            if ($serviceRow !== []) {
                array_unshift($rows, $serviceRow);
            }
        }

        if (in_array($normalizedTool, ['update_service_activity', 'delete_service_activity'], true)) {
            $activityRow = $this->serviceActivityContextPreviewRow($arguments);

            if ($activityRow !== []) {
                array_unshift($rows, $activityRow);
            }
        }

        if (in_array($normalizedTool, ['update_price_table', 'upsert_price_table_items', 'delete_price_table'], true)) {
            $tableRow = $this->priceTableContextPreviewRow($arguments);

            if ($tableRow !== []) {
                array_unshift($rows, $tableRow);
            }
        }

        if (in_array($normalizedTool, ['update_branch', 'delete_branch'], true)) {
            $branchRow = $this->branchContextPreviewRow($arguments);

            if ($branchRow !== []) {
                array_unshift($rows, $branchRow);
            }
        }

        if (in_array($normalizedTool, ['update_warehouse', 'delete_warehouse'], true)) {
            $warehouseRow = $this->warehouseContextPreviewRow($arguments);

            if ($warehouseRow !== []) {
                array_unshift($rows, $warehouseRow);
            }
        }

        if (in_array($normalizedTool, ['update_tax_group', 'update_tax_group_rules', 'delete_tax_group'], true)) {
            $taxGroupRow = $this->taxGroupContextPreviewRow($arguments);

            if ($taxGroupRow !== [] && ($rows === [] || ($rows[0]['label'] ?? null) !== 'Grupo tributário')) {
                array_unshift($rows, $taxGroupRow);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    /**
     * Prévia para tools sem builder próprio: lista os campos enviados, sem ids técnicos.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    private function genericPreviewRows(array $payload): array
    {
        return collect($payload)
            ->reject(fn ($value, $key) => $value === null || $value === '' || $key === 'id' || str_ends_with((string) $key, '_id'))
            ->map(fn ($value, $key) => [
                'label' => Str::of((string) $key)->replace('_', ' ')->ucfirst()->toString(),
                'value' => match (true) {
                    is_bool($value) => $value ? 'Sim' : 'Não',
                    is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
                    default => $value,
                },
                'source' => 'usuário',
            ])
            ->values()
            ->all();
    }

    private function resolveApprovalPayload(array $arguments): array
    {
        $payload = $arguments['payload'] ?? null;

        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : [];
        }

        if (is_array($payload) && $payload !== []) {
            return collect($payload)
                ->except(['partner_id', 'field_sources'])
                ->all();
        }

        $ruleKeys = ['icms', 'ipi', 'pis', 'cofins', 'ibs_cbs', 'state_rules'];
        $fromArguments = collect($arguments)->only($ruleKeys)->filter(
            fn ($value) => is_array($value) && $value !== [],
        )->all();

        if ($fromArguments !== []) {
            return $fromArguments;
        }

        return collect($arguments)
            ->except([
                'partner_id',
                'field_sources',
                'payload',
                'tax_group_id',
                'product_id',
                'partner_id',
                'ncm_id',
                'operation_nature_id',
                'interstate_rate_id',
                'contract_template_id',
                'branch_id',
                'warehouse_id',
                'price_table_id',
                'service_id',
                'service_activity_id',
                'financial_account_id',
                'chart_of_account_id',
                'payment_method_id',
                'fiscal_document_id',
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function partnerContextPreviewRow(array $arguments): array
    {
        $partnerId = $arguments['partner_id'] ?? null;

        if (! is_string($partnerId) || $partnerId === '') {
            return [];
        }

        $partner = Partner::query()->find($partnerId);

        if (! $partner) {
            return [];
        }

        $value = $partner->name;

        if ($partner->document) {
            $partnerType = $partner->type instanceof \BackedEnum
                ? $partner->type->value
                : $partner->type;
            $formatted = $this->partnerService->formatDocumentForDisplay($partner->document, $partnerType);
            $value .= ' — '.($formatted ?? $partner->document);
        }

        return [
            'label' => 'Parceiro',
            'value' => $value,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function productContextPreviewRow(array $arguments): array
    {
        $productId = $arguments['product_id'] ?? null;

        if (! is_string($productId) || $productId === '') {
            return [];
        }

        $product = Product::query()->find($productId);

        if (! $product) {
            return [];
        }

        $value = $product->name;

        if ($product->sku) {
            $value .= ' — '.$product->sku;
        }

        return [
            'label' => 'Produto',
            'value' => $value,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function serviceContextPreviewRow(array $arguments): array
    {
        $serviceId = $arguments['service_id'] ?? null;

        if (! is_string($serviceId) || $serviceId === '') {
            return [];
        }

        $service = Product::query()->catalogServices()->find($serviceId);

        if (! $service) {
            return [];
        }

        $value = $service->name;

        if ($service->sku) {
            $value .= ' — '.$service->sku;
        }

        return [
            'label' => 'Serviço',
            'value' => $value,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function serviceActivityContextPreviewRow(array $arguments): array
    {
        $activityId = $arguments['service_activity_id'] ?? null;

        if (! is_string($activityId) || $activityId === '') {
            return [];
        }

        $activity = ServiceActivity::query()->find($activityId);

        if (! $activity) {
            return [];
        }

        $value = $activity->description;

        if ($activity->service_code) {
            $value = $activity->service_code.' — '.$value;
        }

        return [
            'label' => 'Atividade',
            'value' => $value,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function priceTableContextPreviewRow(array $arguments): array
    {
        $tableId = $arguments['price_table_id'] ?? null;

        if (! is_string($tableId) || $tableId === '') {
            return [];
        }

        $table = PriceTable::query()->find($tableId);

        if (! $table) {
            return [];
        }

        return [
            'label' => 'Tabela',
            'value' => $table->name,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function branchContextPreviewRow(array $arguments): array
    {
        $branchId = $arguments['branch_id'] ?? null;

        if (! is_string($branchId) || $branchId === '') {
            return [];
        }

        $branch = Branch::query()->find($branchId);

        if (! $branch) {
            return [];
        }

        $value = $branch->name;

        if ($branch->document) {
            $value .= ' — '.$branch->document;
        }

        return [
            'label' => 'Filial',
            'value' => $value,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function warehouseContextPreviewRow(array $arguments): array
    {
        $warehouseId = $arguments['warehouse_id'] ?? null;

        if (! is_string($warehouseId) || $warehouseId === '') {
            return [];
        }

        $warehouse = Warehouse::query()->find($warehouseId);

        if (! $warehouse) {
            return [];
        }

        $value = $warehouse->name;

        if ($warehouse->code) {
            $value .= ' ('.$warehouse->code.')';
        }

        return [
            'label' => 'Depósito',
            'value' => $value,
            'source' => 'cadastro',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{label: string, value: string, source: string}|array{}
     */
    private function taxGroupContextPreviewRow(array $arguments): array
    {
        $taxGroupId = $arguments['tax_group_id'] ?? null;

        if (! is_string($taxGroupId) || $taxGroupId === '') {
            return [];
        }

        $group = TaxGroup::query()->find($taxGroupId);

        if (! $group) {
            return [];
        }

        return [
            'label' => 'Grupo tributário',
            'value' => $group->name,
            'source' => 'cadastro',
        ];
    }
}
