<?php

namespace App\Services\Ai;

use App\Ai\Capabilities\CapabilityAugmentedAgent;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Contracts\CopilotCapability;
use App\Ai\Capabilities\Results\CopilotResultBlockValidator;
use App\Ai\Capabilities\Results\PresentCopilotResultTool;
use App\Ai\Capabilities\Results\ResultBlockContext;
use App\Ai\Runtime\AgentKernel;
use App\Ai\Runtime\AiTextStreamBroadcaster;
use App\Ai\Runtime\ConversationHistory;
use App\Ai\Runtime\UnfulfilledAnnouncementGuard;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Ai\Support\PartnerPayloadValidator;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ScreenApprovalExecutor;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Events\Realtime\AiMessageSent;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\Partner\PartnerService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

class AiChatService
{
    public function __construct(
        private readonly PartnerPayloadValidator $payloadValidator,
        private readonly ConversationEntityStore $entityStore,
        private readonly PartnerService $partnerService,
        private readonly AiPendingApprovalService $pendingApprovals,
    ) {}

    /**
     * @return array<int, array{name: string, label: string}>
     */
    public function registry(): array
    {
        return [
            ['name' => 'get_partner_schema', 'label' => 'Consultar schema de parceiros'],
            ['name' => 'lookup_partners', 'label' => 'Buscar parceiros'],
            ['name' => 'query_partners', 'label' => 'Consultar parceiros (chat)'],
            ['name' => 'query_products', 'label' => 'Consultar produtos (chat)'],
            ['name' => 'lookup_cnpj', 'label' => 'Consultar CNPJ (ReceitaWS)'],
            ['name' => 'create_partner', 'label' => 'Cadastrar parceiro'],
            ['name' => 'update_partner', 'label' => 'Atualizar parceiro'],
            ['name' => 'delete_partner', 'label' => 'Excluir parceiro'],
            ['name' => 'get_partner_insights', 'label' => 'Consultar locações/financeiro'],
            ['name' => 'propose_list_filter', 'label' => 'Aplicar filtro na listagem'],
            ['name' => 'get_product_label_schema', 'label' => 'Consultar schema de etiquetas'],
            ['name' => 'query_product_labels', 'label' => 'Listar modelos de etiqueta'],
            ['name' => 'get_product_label', 'label' => 'Carregar etiqueta'],
            ['name' => 'create_product_label', 'label' => 'Criar etiqueta'],
            ['name' => 'update_product_label', 'label' => 'Atualizar etiqueta'],
            ['name' => 'update_product_label_design', 'label' => 'Alterar design da etiqueta'],
            ['name' => 'duplicate_product_label', 'label' => 'Duplicar etiqueta'],
            ['name' => 'delete_product_label', 'label' => 'Excluir etiqueta'],
            ['name' => 'get_product_schema', 'label' => 'Consultar schema de produtos'],
            ['name' => 'lookup_products', 'label' => 'Buscar produtos'],
            ['name' => 'create_product', 'label' => 'Cadastrar produto'],
            ['name' => 'update_product', 'label' => 'Atualizar produto'],
            ['name' => 'delete_product', 'label' => 'Excluir produto'],
            ['name' => 'get_service_schema', 'label' => 'Consultar schema de serviços'],
            ['name' => 'query_services', 'label' => 'Consultar serviços (chat)'],
            ['name' => 'lookup_services', 'label' => 'Buscar serviços'],
            ['name' => 'create_service', 'label' => 'Cadastrar serviço'],
            ['name' => 'update_service', 'label' => 'Atualizar serviço'],
            ['name' => 'delete_service', 'label' => 'Excluir serviço'],
            ['name' => 'get_service_activity_schema', 'label' => 'Consultar schema de atividades'],
            ['name' => 'query_service_activities', 'label' => 'Listar atividades de serviço'],
            ['name' => 'lookup_service_activities', 'label' => 'Buscar atividades de serviço'],
            ['name' => 'lookup_lc116', 'label' => 'Consultar catálogo LC 116'],
            ['name' => 'create_service_activity', 'label' => 'Cadastrar atividade de serviço'],
            ['name' => 'update_service_activity', 'label' => 'Atualizar atividade de serviço'],
            ['name' => 'delete_service_activity', 'label' => 'Excluir atividade de serviço'],
            ['name' => 'get_product_unit_schema', 'label' => 'Consultar schema de unidades'],
            ['name' => 'query_product_units', 'label' => 'Listar unidades'],
            ['name' => 'create_product_unit', 'label' => 'Criar unidade'],
            ['name' => 'update_product_unit', 'label' => 'Atualizar unidade'],
            ['name' => 'delete_product_unit', 'label' => 'Excluir unidade'],
            ['name' => 'get_price_table_schema', 'label' => 'Consultar schema de tabelas de preço'],
            ['name' => 'query_price_tables', 'label' => 'Listar tabelas de preço'],
            ['name' => 'create_price_table', 'label' => 'Criar tabela de preço'],
            ['name' => 'update_price_table', 'label' => 'Atualizar tabela de preço'],
            ['name' => 'upsert_price_table_items', 'label' => 'Alterar preços na tabela'],
            ['name' => 'delete_price_table', 'label' => 'Excluir tabela de preço'],
            ['name' => 'get_branch_schema', 'label' => 'Consultar schema de filiais'],
            ['name' => 'query_branches', 'label' => 'Consultar filiais (chat)'],
            ['name' => 'lookup_branches', 'label' => 'Buscar filiais'],
            ['name' => 'create_branch', 'label' => 'Cadastrar filial'],
            ['name' => 'update_branch', 'label' => 'Atualizar filial'],
            ['name' => 'delete_branch', 'label' => 'Excluir filial'],
            ['name' => 'get_warehouse_schema', 'label' => 'Consultar schema de depósitos'],
            ['name' => 'query_warehouses', 'label' => 'Consultar depósitos (chat)'],
            ['name' => 'lookup_warehouses', 'label' => 'Buscar depósitos'],
            ['name' => 'create_warehouse', 'label' => 'Cadastrar depósito'],
            ['name' => 'update_warehouse', 'label' => 'Atualizar depósito'],
            ['name' => 'delete_warehouse', 'label' => 'Excluir depósito'],
            ['name' => 'get_cost_center_schema', 'label' => 'Consultar schema de centros de custo'],
            ['name' => 'query_cost_centers', 'label' => 'Listar centros de custo'],
            ['name' => 'create_cost_center', 'label' => 'Criar centro de custo'],
            ['name' => 'update_cost_center', 'label' => 'Atualizar centro de custo'],
            ['name' => 'get_chart_of_account_schema', 'label' => 'Consultar schema do plano de contas'],
            ['name' => 'query_chart_of_accounts', 'label' => 'Listar plano de contas'],
            ['name' => 'create_chart_of_account', 'label' => 'Criar conta contábil'],
            ['name' => 'update_chart_of_account', 'label' => 'Atualizar conta contábil'],
            ['name' => 'delete_chart_of_account', 'label' => 'Excluir conta contábil'],
            ['name' => 'get_payment_method_schema', 'label' => 'Consultar schema de formas de pagamento'],
            ['name' => 'query_payment_methods', 'label' => 'Listar formas de pagamento'],
            ['name' => 'create_payment_method', 'label' => 'Criar forma de pagamento'],
            ['name' => 'update_payment_method', 'label' => 'Atualizar forma de pagamento'],
            ['name' => 'delete_payment_method', 'label' => 'Excluir forma de pagamento'],
            ['name' => 'get_financial_account_schema', 'label' => 'Consultar schema de contas financeiras'],
            ['name' => 'query_financial_accounts', 'label' => 'Listar contas financeiras'],
            ['name' => 'create_financial_account', 'label' => 'Criar conta financeira'],
            ['name' => 'update_financial_account', 'label' => 'Atualizar conta financeira'],
            ['name' => 'delete_financial_account', 'label' => 'Excluir conta financeira'],
            ['name' => 'get_tax_group_schema', 'label' => 'Consultar schema de tributações'],
            ['name' => 'query_tax_groups', 'label' => 'Listar tributações'],
            ['name' => 'get_tax_group', 'label' => 'Carregar tributação'],
            ['name' => 'create_tax_group', 'label' => 'Cadastrar tributação'],
            ['name' => 'update_tax_group', 'label' => 'Atualizar tributação'],
            ['name' => 'update_tax_group_rules', 'label' => 'Alterar regras tributárias'],
            ['name' => 'delete_tax_group', 'label' => 'Excluir tributação'],
            ['name' => 'propose_tax_group_list_filter', 'label' => 'Filtrar tributações'],
            ['name' => 'get_fiscal_rejection_schema', 'label' => 'Playbook rejeição NF-e'],
            ['name' => 'get_fiscal_rejection_context', 'label' => 'Diagnóstico NF-e rejeitada'],
            ['name' => 'explain_sefaz_status', 'label' => 'Explicar cStat SEFAZ'],
            ['name' => 'propose_retransmit_fiscal_document', 'label' => 'Retransmitir NF-e à SEFAZ'],
            ['name' => 'get_ncm_schema', 'label' => 'Consultar schema de NCM'],
            ['name' => 'query_ncms', 'label' => 'Listar NCMs'],
            ['name' => 'lookup_ncms', 'label' => 'Buscar NCM'],
            ['name' => 'create_ncm', 'label' => 'Cadastrar NCM'],
            ['name' => 'update_ncm', 'label' => 'Atualizar NCM'],
            ['name' => 'delete_ncm', 'label' => 'Excluir NCM'],
            ['name' => 'sync_ncms', 'label' => 'Sincronizar NCMs'],
            ['name' => 'get_operation_nature_schema', 'label' => 'Consultar schema de naturezas'],
            ['name' => 'query_operation_natures', 'label' => 'Listar naturezas'],
            ['name' => 'lookup_operation_natures', 'label' => 'Buscar naturezas'],
            ['name' => 'create_operation_nature', 'label' => 'Cadastrar natureza'],
            ['name' => 'update_operation_nature', 'label' => 'Atualizar natureza'],
            ['name' => 'delete_operation_nature', 'label' => 'Excluir natureza'],
            ['name' => 'propose_operation_nature_list_filter', 'label' => 'Filtrar naturezas'],
            ['name' => 'get_interstate_rate_schema', 'label' => 'Consultar schema ICMS interestadual'],
            ['name' => 'query_interstate_rates', 'label' => 'Listar alíquotas interestaduais'],
            ['name' => 'create_interstate_rate', 'label' => 'Cadastrar alíquota interestadual'],
            ['name' => 'update_interstate_rate', 'label' => 'Atualizar alíquota interestadual'],
            ['name' => 'delete_interstate_rate', 'label' => 'Excluir alíquota interestadual'],
            ['name' => 'sync_interstate_rates', 'label' => 'Sincronizar alíquotas interestaduais'],
            ['name' => 'get_contract_template_schema', 'label' => 'Consultar schema de modelos de contrato'],
            ['name' => 'query_contract_templates', 'label' => 'Listar modelos de contrato'],
            ['name' => 'create_contract_template', 'label' => 'Cadastrar modelo de contrato'],
            ['name' => 'update_contract_template', 'label' => 'Atualizar modelo de contrato'],
            ['name' => 'delete_contract_template', 'label' => 'Excluir modelo de contrato'],
        ];
    }

    public function findOrCreateConversation(User $user, AiAssistantContext $context): AiConversation
    {
        $contextKey = $context->contextKey();

        $conversation = AiConversation::query()
            ->where('user_id', $user->id)
            ->where('context_key', $contextKey)
            ->where('status', 'active')
            ->latest()
            ->first();

        if ($conversation) {
            $conversation->update([
                'context' => $this->entityStore->mergeConversationContext(
                    $conversation->context,
                    $context->toArray(),
                ),
            ]);

            return $conversation;
        }

        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'Nova conversa',
            'context_key' => $contextKey,
            'context' => $context->toArray(),
            'status' => 'active',
        ]);
    }

    /**
     * @return Collection<int, AiConversation>
     */
    public function listConversations(User $user, AiAssistantContext $context, int $limit = 25): Collection
    {
        return AiConversation::query()
            ->where('user_id', $user->id)
            ->where('context_key', $context->contextKey())
            ->withCount('messages')
            ->with([
                'firstUserMessage',
                'messages' => fn ($query) => $query->latest()->limit(1),
            ])
            ->latest('updated_at')
            ->limit($limit)
            ->get();
    }

    public function createConversation(User $user, AiAssistantContext $context): AiConversation
    {
        $contextKey = $context->contextKey();

        AiConversation::query()
            ->where('user_id', $user->id)
            ->where('context_key', $contextKey)
            ->where('status', 'active')
            ->update(['status' => 'archived']);

        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'Nova conversa',
            'context_key' => $contextKey,
            'context' => $context->toArray(),
            'status' => 'active',
            'pending_approvals' => null,
        ]);
    }

    public function loadConversation(User $user, string $conversationId): AiConversation
    {
        return AiConversation::query()
            ->where('user_id', $user->id)
            ->with('messages')
            ->findOrFail($conversationId);
    }

    /**
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}
     */
    public function processMessage(
        AiConversation $conversation,
        User $user,
        string $message,
        AiAssistantContext $context,
        bool $hideFromUi = false,
    ): array {
        $conversation = $this->stageIncomingUserMessage($conversation, $message, $context, $hideFromUi);

        return $this->completeMessageTurn($conversation, $user, $message, $context, $hideFromUi);
    }

    public function stageIncomingUserMessage(
        AiConversation $conversation,
        string $message,
        AiAssistantContext $context,
        bool $hideFromUi = false,
    ): AiConversation {
        $context = $this->contextForConversation($conversation, $context);
        $conversation->update(['context' => $context->toArray()]);

        $userMetadata = $hideFromUi ? ['ui_hidden' => true] : null;
        $this->addMessage($conversation, 'user', $message, null, $userMetadata);

        if ($hideFromUi && $context->isFiscalRejectionContext()) {
            $detail = trim((string) ($context->context['rejection_detail'] ?? ''));
            $title = $this->truncateConversationTitle($this->normalizeConversationTitle(
                $detail !== '' ? $detail : 'Rejeição NF-e',
            ));

            if ($title !== '') {
                $conversation->update(['title' => $title]);
            }
        } else {
            $this->refreshConversationTitle($conversation, $message);
        }

        return $conversation->fresh('messages');
    }

    /**
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}
     */
    public function completeMessageTurn(
        AiConversation $conversation,
        User $user,
        string $message,
        AiAssistantContext $context,
        bool $hideFromUi = false,
    ): array {
        $context = $this->contextForConversation($conversation, $context);

        if ($blocked = $this->blockedTurn($conversation, $context)) {
            return $blocked;
        }

        try {
            $meta = ['conversation_id' => $conversation->id, 'user_id' => $user->id];
            $response = AiUsageContext::scope($this->usageOrigin($conversation, $user, $context), function () use ($conversation, $user, $context, $message, $meta) {
                $agent = $this->makeAgent($conversation, $user, $context);
                $response = app(AgentKernel::class)->prompt($agent, $message, AgentKernel::ROLE_SCREEN, $meta, stream: AiTextStreamBroadcaster::forConversation($conversation));

                return app(UnfulfilledAnnouncementGuard::class)->resolve(
                    $response,
                    fn (array $turnMessages) => $this->makeAgent($conversation, $user, $context, $turnMessages),
                    $message,
                    AgentKernel::ROLE_SCREEN,
                    $meta,
                );
            });
        } catch (Throwable $exception) {
            report($exception);

            // A pergunta já foi salva: responder mantém a conversa consistente (sem duas mensagens seguidas do usuário).
            $assistant = $this->addMessage($conversation, 'assistant', 'Não consegui responder agora. Tente de novo em instantes.');
            $this->broadcastMessage($conversation, $assistant);

            return ['conversation' => $conversation->fresh('messages'), 'ui_actions' => []];
        }

        return $this->persistAgentResponse($conversation, $response, $context, $hideFromUi);
    }

    /**
     * Grava o pedido da ferramenta como mensagem do usuário (rótulo legível + intenção estruturada no metadata).
     *
     * @param  array<string, mixed>  $input
     */
    public function stageCapabilityMessage(
        AiConversation $conversation,
        CopilotCapability $capability,
        array $input,
        AiAssistantContext $context,
    ): AiConversation {
        $context = $this->contextForConversation($conversation, $context);
        $conversation->update(['context' => $context->toArray()]);

        $label = $capability->userMessage($input);

        $this->addMessage($conversation, 'user', $label, null, [
            'capability' => [
                'key' => $capability->key(),
                'label' => $capability->label(),
                'icon' => $capability->icon(),
                'input' => $input,
            ],
        ]);
        $this->refreshConversationTitle($conversation, $label);

        return $conversation->fresh('messages');
    }

    /**
     * Executa a ferramenta pelo copiloto especialista da tela e grava o resultado (texto + blocos validados).
     *
     * @param  array<string, mixed>  $input
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}
     */
    public function completeCapabilityTurn(
        AiConversation $conversation,
        User $user,
        CopilotCapability $capability,
        array $input,
        AiAssistantContext $context,
    ): array {
        $context = $this->contextForConversation($conversation, $context);

        if ($blocked = $this->blockedTurn($conversation, $context)) {
            return $blocked;
        }

        try {
            $scope = CapabilityScope::fromContext($context);
            $blockContext = new ResultBlockContext($user, $scope, $capability->allowedBlocks(), $input);

            $agent = new CapabilityAugmentedAgent(
                $this->makeAgent($conversation, $user, $context),
                $capability,
                $capability->instructions($scope, $input),
                [
                    ...$capability->tools($user, $scope, $input),
                    new PresentCopilotResultTool($blockContext, app(CopilotResultBlockValidator::class)),
                ],
            );

            $response = AiUsageContext::scope(
                [...$this->usageOrigin($conversation, $user, $context), 'capability' => $capability->key()],
                fn () => app(AgentKernel::class)->prompt(
                    $agent,
                    "Execute agora a ferramenta \"{$capability->label()}\" para o contexto atual da tela.",
                    AgentKernel::ROLE_SCREEN,
                    ['conversation_id' => $conversation->id, 'user_id' => $user->id],
                    stream: AiTextStreamBroadcaster::forConversation($conversation),
                ),
            );
        } catch (Throwable $exception) {
            report($exception);

            $assistant = $this->addMessage($conversation, 'assistant', 'Não consegui concluir a análise agora. Tente de novo em instantes.', null, [
                'capability' => ['key' => $capability->key(), 'label' => $capability->label()],
            ]);
            $this->broadcastMessage($conversation, $assistant);

            return ['conversation' => $conversation->fresh('messages'), 'ui_actions' => []];
        }

        return $this->persistAgentResponse($conversation, $response, $context, false, $capability, $input, $blockContext);
    }

    /**
     * Origem do turno para o log de uso de IA: a tela onde o usuário está e qual copiloto respondeu.
     *
     * @return array<string, mixed>
     */
    private function usageOrigin(AiConversation $conversation, User $user, AiAssistantContext $context): array
    {
        return [
            'source' => $context->route === 'cockpit.index' ? AiUsageSource::CockpitGia : AiUsageSource::ScreenCopilot,
            'screen_key' => $context->screenAgentKey(),
            'route_name' => $context->route,
            'conversation_id' => $conversation->id,
            'user_id' => $user->id,
        ];
    }

    /**
     * Limite mensal de tokens e módulo contratado: responde no chat em vez de chamar o modelo.
     *
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}|null
     */
    private function blockedTurn(AiConversation $conversation, AiAssistantContext $context): ?array
    {
        $message = match (true) {
            ! app(AgentKernel::class)->withinMonthlyLimit() => 'O limite mensal de uso da IA da empresa foi atingido. Fale com o administrador para ampliar o limite.',
            ! app(ScreenAgentRegistry::class)->isAvailableForCompany($context->screenAgentKey()) => 'Este assistente não está disponível para os módulos contratados pela empresa.',
            default => null,
        };

        if ($message === null) {
            return null;
        }

        $assistant = $this->addMessage($conversation, 'assistant', $message);
        $this->broadcastMessage($conversation, $assistant);

        return ['conversation' => $conversation->fresh('messages'), 'ui_actions' => []];
    }

    /**
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}
     */
    public function confirmPendingApprovals(AiConversation $conversation, User $user, AiAssistantContext $context): array
    {
        $context = $this->contextForConversation($conversation, $context);
        $pending = $this->claimPendingApprovals($conversation);

        if ($pending->isEmpty()) {
            $assistant = $this->addMessage($conversation, 'assistant', 'Não há ação pendente para confirmar.');
            $this->broadcastMessage($conversation, $assistant);

            return ['conversation' => $conversation->fresh('messages'), 'ui_actions' => []];
        }

        $executor = app(ScreenApprovalExecutor::class);
        $uiActions = [];
        $messages = [];
        $executed = [];
        $resultBlocks = [];

        foreach ($pending->values() as $index => $approval) {
            $skipped = $pending->count() - $index - 1;

            try {
                $approval = $this->pendingApprovals->normalizeApproval($approval, $conversation->context);
                $result = $executor->execute($approval, $context);
                $messages[] = $executor->resultMessage($result, (string) ($approval['tool'] ?? ''));
                $executed[] = ['tool' => (string) ($approval['tool'] ?? ''), 'result' => collect($result)->except(['ui_actions', 'preview', 'result_blocks'])->all()];

                if (isset($result['result_blocks']) && is_array($result['result_blocks'])) {
                    $resultBlocks = [...$resultBlocks, ...array_values(array_filter($result['result_blocks'], 'is_array'))];
                }

                if (isset($result['ui_actions']) && is_array($result['ui_actions'])) {
                    $uiActions = array_merge($uiActions, $result['ui_actions']);
                }

                if (isset($result['error'])) {
                    $messages[] = $this->skippedApprovalsMessage($skipped);
                    break;
                }

                $this->rememberEntityFromMutation($conversation, $result, (string) ($approval['tool'] ?? ''));
                $conversation->refresh();
                $context = $this->contextForConversation($conversation, $context);
            } catch (Throwable $exception) {
                report($exception);

                $failure = match (true) {
                    str_contains($exception->getMessage(), 'partners_document_digits_unique') => 'Já existe parceiro cadastrado com este CPF/CNPJ. Use LookupPartnersTool e UpdatePartnerTool para alterar o cadastro existente.',
                    $exception instanceof UniqueConstraintViolationException => 'Já existe um cadastro com estes dados (registro duplicado). Nada foi gravado.',
                    default => 'Não foi possível concluir a ação. Tente novamente ou cadastre manualmente.',
                };
                $messages[] = $failure;
                $messages[] = $this->skippedApprovalsMessage($skipped);
                $executed[] = ['tool' => (string) ($approval['tool'] ?? ''), 'result' => ['error' => $failure]];
                break;
            }
        }

        if ($executed !== []) {
            $this->addMessage(
                $conversation,
                'assistant',
                '[Resultado das ações confirmadas pelo usuário] '.Str::limit(json_encode($executed, JSON_UNESCAPED_UNICODE), 4000),
                null,
                ['ui_hidden' => true],
            );
        }

        $assistant = $this->addMessage(
            $conversation,
            'assistant',
            implode("\n", array_filter($messages)) ?: 'Ação concluída.',
            null,
            array_filter(['ui_actions' => $uiActions, 'blocks' => $resultBlocks]),
        );

        $this->broadcastMessage($conversation, $assistant);

        return [
            'conversation' => $conversation->fresh('messages'),
            'ui_actions' => $uiActions,
        ];
    }

    private function skippedApprovalsMessage(int $skipped): ?string
    {
        return match (true) {
            $skipped <= 0 => null,
            $skipped === 1 => 'A outra ação pendente não foi executada; peça de novo se ainda quiser.',
            default => "As outras {$skipped} ações pendentes não foram executadas; peça de novo se ainda quiser.",
        };
    }

    /**
     * Retira as aprovações pendentes da conversa de forma atômica: só um pedido (clique duplo, duas abas,
     * job repetido) consegue executá-las; os demais encontram a lista vazia.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function claimPendingApprovals(AiConversation $conversation): Collection
    {
        return DB::connection($conversation->getConnectionName())->transaction(function () use ($conversation) {
            $locked = AiConversation::query()->whereKey($conversation->getKey())->lockForUpdate()->first();
            $claimed = is_array($locked?->pending_approvals) ? $locked->pending_approvals : [];

            if ($claimed !== []) {
                $locked->update(['pending_approvals' => null]);
            }

            $conversation->setAttribute('pending_approvals', null);

            return collect($claimed);
        });
    }

    /**
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}
     */
    public function rejectPendingApprovals(AiConversation $conversation): array
    {
        $this->claimPendingApprovals($conversation);
        $assistant = $this->addMessage($conversation, 'assistant', 'Ação cancelada.');
        $this->broadcastMessage($conversation, $assistant);

        return ['conversation' => $conversation->fresh('messages'), 'ui_actions' => []];
    }

    /**
     * @return array{conversation: AiConversation, ui_actions: array<int, mixed>}
     */
    private function persistAgentResponse(
        AiConversation $conversation,
        AgentResponse $response,
        ?AiAssistantContext $context = null,
        bool $hideFromUi = false,
        ?CopilotCapability $capability = null,
        array $capabilityInput = [],
        ?ResultBlockContext $blockContext = null,
    ): array {
        $text = trim($response->text);
        $uiActions = [];
        $preview = null;
        $actions = [];

        if ($response->hasPendingApprovals()) {
            $resolved = $this->pendingApprovals->resolveFromAgentResponse($response, $conversation->context, $context);
            $pending = $resolved['pending'];

            if ($capability !== null) {
                // A tool de correção pode ser da ferramenta (não do especialista): o executor a reconstrói por aqui.
                $pending = array_map(fn (array $approval) => [
                    ...$approval,
                    'capability' => $capability->key(),
                    'capability_input' => $capabilityInput,
                ], $pending);
                $resolved['actions']['pending_approvals'] = $pending;
            }

            $conversation->update(['pending_approvals' => $pending]);

            $actions = $resolved['actions'];
            $preview = $resolved['metadata']['preview'] ?? null;
            $text = $resolved['text'];
        } else {
            $conversation->update(['pending_approvals' => null]);
            $uiActions = $this->extractUiActions($response);
            $this->rememberEntitiesFromResponse($conversation, $response);
            $actions = [];
            $preview = null;
            $text = trim($response->text) ?: 'Pronto.';
        }

        $assistantMetadata = [
            'preview' => $preview ?? null,
            'ui_actions' => $uiActions ?? [],
            'confirmation_only' => $response->hasPendingApprovals(),
        ];

        $blocks = $this->extractResultBlocks($response);

        if ($blocks === [] && $blockContext !== null && ! $response->hasPendingApprovals()) {
            $blocks = $this->fallbackResultBlocks($blockContext);
        }

        if ($blocks !== []) {
            $assistantMetadata['blocks'] = $blocks;
        }

        if ($capability !== null) {
            $assistantMetadata['capability'] = ['key' => $capability->key(), 'label' => $capability->label()];
        }

        if ($hideFromUi) {
            $assistantMetadata['ui_hidden'] = true;
        }

        $assistant = $this->addMessage($conversation, 'assistant', $text ?: 'Pronto.', $actions ?: null, $assistantMetadata);

        $this->broadcastMessage($conversation, $assistant);

        return [
            'conversation' => $conversation->fresh('messages'),
            'ui_actions' => $uiActions,
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function extractUiActions(AgentResponse $response): array
    {
        $actions = [];

        foreach ($response->toolResults as $result) {
            $decoded = is_string($result->result) ? json_decode($result->result, true) : $result->result;

            if (is_array($decoded) && isset($decoded['ui_actions'])) {
                $actions = array_merge($actions, $decoded['ui_actions']);
            }
        }

        foreach ($response->steps as $step) {
            foreach ($step->toolResults as $result) {
                $decoded = is_string($result->result) ? json_decode($result->result, true) : $result->result;

                if (is_array($decoded) && isset($decoded['ui_actions'])) {
                    $actions = array_merge($actions, $decoded['ui_actions']);
                }
            }
        }

        return $actions;
    }

    /**
     * @param  array<int, Message>  $turnMessages  mensagens do turno atual acrescentadas ao histórico (continuação)
     */
    /**
     * Blocos validados da última apresentação de resultado (PresentCopilotResultTool) do turno.
     *
     * @return list<array<string, mixed>>
     */
    private function extractResultBlocks(AgentResponse $response): array
    {
        $blocks = [];
        $results = [
            ...collect($response->steps)->flatMap(fn ($step) => $step->toolResults)->all(),
            ...$response->toolResults,
        ];

        foreach ($results as $result) {
            $decoded = is_string($result->result) ? json_decode($result->result, true) : $result->result;

            if (is_array($decoded) && ! empty($decoded['result_blocks']) && is_array($decoded['result_blocks'])) {
                $blocks = array_values($decoded['result_blocks']);
            }
        }

        return $blocks;
    }

    /**
     * O modelo terminou a ferramenta sem estruturar o resultado: monta pelo servidor o que é
     * determinístico (relatório de auditoria e cobertura das verificações), sem nada inventado.
     *
     * @return list<array<string, mixed>>
     */
    private function fallbackResultBlocks(ResultBlockContext $blockContext): array
    {
        $candidates = [];

        if (in_array('audit_report', $blockContext->allowedBlocks, true)) {
            $candidates[] = ['type' => 'audit_report'];
        }

        if (in_array('analysis_coverage', $blockContext->allowedBlocks, true) && $blockContext->probeRun()['checked'] !== []) {
            $candidates[] = ['type' => 'analysis_coverage', 'note' => 'Resumo das verificações montado pelo sistema.'];
        }

        if ($candidates === []) {
            return [];
        }

        return app(CopilotResultBlockValidator::class)->validate($candidates, $blockContext)['blocks'];
    }

    private function makeAgent(AiConversation $conversation, User $user, AiAssistantContext $context, array $turnMessages = []): Agent
    {
        $history = ConversationHistory::recent($conversation, (int) config('ai_assistant.max_history_messages', 30));

        $definition = app(ScreenAgentRegistry::class)->getForCompany($context->screenAgentKey());

        return $definition->makeAgent($user, $context, [...$history, ...$turnMessages]);
    }

    private function rememberEntitiesFromResponse(AiConversation $conversation, AgentResponse $response): void
    {
        $results = [];

        foreach ($response->toolResults as $result) {
            $results[] = $result->result;
        }

        foreach ($response->steps as $step) {
            foreach ($step->toolResults as $result) {
                $results[] = $result->result;
            }
        }

        foreach ($results as $result) {
            $decoded = is_string($result) ? json_decode($result, true) : $result;

            if (! is_array($decoded)) {
                continue;
            }

            $this->entityStore->rememberFromToolResult($conversation, $decoded);
            $this->entityStore->rememberProductLabel($conversation, $decoded);
            $this->entityStore->rememberProduct($conversation, $decoded);
            $this->entityStore->rememberService($conversation, $decoded);
            $this->entityStore->rememberServiceActivity($conversation, $decoded);
            $this->entityStore->rememberProductUnit($conversation, $decoded);
            $this->entityStore->rememberPriceTable($conversation, $decoded);
            $this->entityStore->rememberTaxGroup($conversation, $decoded);
            $this->entityStore->rememberNcm($conversation, $decoded);
            $this->entityStore->rememberOperationNature($conversation, $decoded);
            $this->entityStore->rememberInterstateRate($conversation, $decoded);
            $this->entityStore->rememberContractTemplate($conversation, $decoded);
            $this->entityStore->rememberBranch($conversation, $decoded);
            $this->entityStore->rememberWarehouse($conversation, $decoded);
            $this->entityStore->rememberChartOfAccount($conversation, $decoded);
            $this->entityStore->rememberCostCenter($conversation, $decoded);
            $this->entityStore->rememberPaymentMethod($conversation, $decoded);
            $this->entityStore->rememberFinancialAccount($conversation, $decoded);
            $this->entityStore->rememberPdvRegister($conversation, $decoded);
            $this->entityStore->rememberPdvScale($conversation, $decoded);
            $this->entityStore->rememberStatusDefinition($conversation, $decoded);
            $this->entityStore->rememberCustomField($conversation, $decoded);
            $this->entityStore->rememberLookup($conversation, $decoded);
            if (($decoded['products'] ?? null) !== null) {
                $this->entityStore->rememberProductFromLookup($conversation, $decoded);
            }
            if (($decoded['services'] ?? null) !== null) {
                $this->entityStore->rememberServiceFromLookup($conversation, $decoded);
            }
            if (($decoded['activities'] ?? null) !== null) {
                $this->entityStore->rememberServiceActivityFromLookup($conversation, $decoded);
            }
            if (($decoded['branches'] ?? null) !== null) {
                $this->entityStore->rememberBranchFromLookup($conversation, $decoded);
            }
            if (($decoded['warehouses'] ?? null) !== null) {
                $this->entityStore->rememberWarehouseFromLookup($conversation, $decoded);
            }
        }
    }

    private function rememberEntityFromMutation(AiConversation $conversation, array $result, string $tool): void
    {
        $this->entityStore->rememberFromToolResult($conversation, $result);
        $conversation->refresh();

        $normalized = app(ScreenApprovalExecutor::class)->normalizeToolName($tool);

        match ($normalized) {
            'create_partner', 'update_partner' => $this->entityStore->rememberPartner($conversation, $result),
            'create_product', 'update_product' => $this->entityStore->rememberProduct($conversation, $result),
            'create_service', 'update_service' => $this->entityStore->rememberService($conversation, $result),
            'create_service_activity', 'update_service_activity' => $this->entityStore->rememberServiceActivity($conversation, $result),
            'create_product_unit', 'update_product_unit' => $this->entityStore->rememberProductUnit($conversation, $result),
            'create_price_table', 'update_price_table', 'upsert_price_table_items' => $this->entityStore->rememberPriceTable($conversation, $result),
            'create_branch', 'update_branch' => $this->entityStore->rememberBranch($conversation, $result),
            'create_warehouse', 'update_warehouse' => $this->entityStore->rememberWarehouse($conversation, $result),
            'create_cost_center', 'update_cost_center' => $this->entityStore->rememberCostCenter($conversation, $result),
            'create_chart_of_account', 'update_chart_of_account' => $this->entityStore->rememberChartOfAccount($conversation, $result),
            'create_payment_method', 'update_payment_method' => $this->entityStore->rememberPaymentMethod($conversation, $result),
            'create_financial_account', 'update_financial_account' => $this->entityStore->rememberFinancialAccount($conversation, $result),
            'create_lookup', 'update_lookup' => $this->entityStore->rememberLookup($conversation, $result),
            'create_pdv_register', 'update_pdv_register' => $this->entityStore->rememberPdvRegister($conversation, $result),
            'create_pdv_scale', 'update_pdv_scale' => $this->entityStore->rememberPdvScale($conversation, $result),
            'create_status_definition', 'update_status_definition' => $this->entityStore->rememberStatusDefinition($conversation, $result),
            'create_custom_field', 'update_custom_field' => $this->entityStore->rememberCustomField($conversation, $result),
            'create_tax_group', 'update_tax_group', 'update_tax_group_rules' => $this->entityStore->rememberTaxGroup($conversation, $result),
            'create_ncm', 'update_ncm' => $this->entityStore->rememberNcm($conversation, $result),
            'create_operation_nature', 'update_operation_nature' => $this->entityStore->rememberOperationNature($conversation, $result),
            'create_interstate_rate', 'update_interstate_rate' => $this->entityStore->rememberInterstateRate($conversation, $result),
            'create_contract_template', 'update_contract_template' => $this->entityStore->rememberContractTemplate($conversation, $result),
            default => null,
        };
    }

    public function addMessage(
        AiConversation $conversation,
        string $role,
        string $content,
        ?array $actions = null,
        ?array $metadata = null,
    ): AiMessage {
        return $conversation->messages()->create([
            'role' => $role,
            'content' => $content,
            'actions' => $actions,
            'metadata' => $metadata,
        ]);
    }

    protected function broadcastMessage(AiConversation $conversation, AiMessage $message): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        AiMessageSent::dispatch(tenant('id'), $conversation->uuid, $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeConversationSummary(AiConversation $conversation): array
    {
        $lastMessage = $conversation->relationLoaded('messages')
            ? $conversation->messages
                ->sortByDesc('created_at')
                ->first(fn (AiMessage $message) => ! $this->isMessageHiddenFromUi($message))
            : $conversation->messages()
                ->latest()
                ->get()
                ->first(fn (AiMessage $message) => ! $this->isMessageHiddenFromUi($message));

        return [
            'id' => $conversation->id,
            'title' => $this->resolveConversationTitle($conversation),
            'status' => $conversation->status,
            'updated_at' => $conversation->updated_at?->toIso8601String(),
            'preview' => $lastMessage?->content ? Str::limit($lastMessage->content, 90) : null,
            'message_count' => $conversation->messages_count ?? $conversation->messages()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeConversation(AiConversation $conversation): array
    {
        $conversation->loadMissing('messages');

        return [
            'id' => $conversation->id,
            'uuid' => $conversation->uuid,
            'title' => $this->resolveConversationTitle($conversation),
            'context_key' => $conversation->context_key,
            'context' => $conversation->context,
            'status' => $conversation->status,
            'pending_approvals' => $conversation->pending_approvals,
            'updated_at' => $conversation->updated_at?->toIso8601String(),
            'messages' => $conversation->messages->sortBy('created_at')->values()->map(fn (AiMessage $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'actions' => $message->actions,
                'metadata' => $message->metadata,
                'created_at' => $message->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    public function resolveConversationTitle(AiConversation $conversation): string
    {
        $stored = $this->normalizeConversationTitle((string) $conversation->title);

        if (! $this->isGenericConversationTitle($stored)) {
            return $stored;
        }

        $fromFirstUser = $this->titleFromFirstUserMessage($conversation);

        if ($fromFirstUser !== '') {
            return $fromFirstUser;
        }

        return $this->isAgentNameTitle($stored) ? 'Nova conversa' : ($stored !== '' ? $stored : 'Nova conversa');
    }

    private function refreshConversationTitle(AiConversation $conversation, string $message): void
    {
        $userCount = $conversation->messages()->where('role', 'user')->count();
        $shouldSet = $userCount === 1 || $this->isGenericConversationTitle((string) $conversation->title);

        if (! $shouldSet) {
            return;
        }

        $source = $userCount === 1
            ? $message
            : ($this->firstUserMessageContent($conversation) ?: $message);

        $title = $this->truncateConversationTitle($this->normalizeConversationTitle($source));

        if ($title !== '') {
            $conversation->update(['title' => $title]);
        }
    }

    private function titleFromFirstUserMessage(AiConversation $conversation): string
    {
        return $this->truncateConversationTitle($this->normalizeConversationTitle(
            $this->firstUserMessageContent($conversation),
        ));
    }

    private function firstUserMessageContent(AiConversation $conversation): string
    {
        if ($conversation->relationLoaded('firstUserMessage')) {
            return trim((string) $conversation->firstUserMessage?->content);
        }

        if ($conversation->relationLoaded('messages')) {
            $message = $conversation->messages
                ->where('role', 'user')
                ->reject(fn (AiMessage $item) => $this->isMessageHiddenFromUi($item))
                ->sortBy([
                    fn (AiMessage $item) => $item->created_at?->timestamp ?? 0,
                    fn (AiMessage $item) => $item->id,
                ])
                ->first();

            return trim((string) ($message?->content ?? ''));
        }

        return trim((string) (
            $conversation->messages()
                ->where('role', 'user')
                ->orderBy('created_at')
                ->orderBy('id')
                ->value('content') ?? ''
        ));
    }

    private function isGenericConversationTitle(string $title): bool
    {
        $normalized = mb_strtolower(trim($title));

        return $normalized === ''
            || $normalized === 'nova conversa'
            || $normalized === 'conversa'
            || $this->isAgentNameTitle($title);
    }

    private function isAgentNameTitle(string $title): bool
    {
        $normalized = mb_strtolower(trim($title));

        if (in_array($normalized, ['elis', 'gia'], true)) {
            return true;
        }

        $agentName = mb_strtolower(trim((string) config('ai_assistant.cockpit.agent_name', 'Gia')));

        return $agentName !== '' && $normalized === $agentName;
    }

    private function truncateConversationTitle(string $title): string
    {
        return Str::limit(trim($title), 60);
    }

    private function normalizeConversationTitle(string $text): string
    {
        $normalized = preg_replace('/\bquantoas\b/iu', 'quantos ', $text) ?? $text;
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }

    /** @deprecated Legacy regex parser — kept for tests until migrated */
    public function parseIntent(string $message): ?array
    {
        return null;
    }

    /** @deprecated */
    public function startConversation(string $userId, string $message): AiConversation
    {
        $user = User::query()->findOrFail($userId);
        $conversation = $this->findOrCreateConversation($user, new AiAssistantContext);
        $this->processMessage($conversation, $user, $message, new AiAssistantContext);

        return $conversation->fresh('messages');
    }

    /** @deprecated */
    public function continueConversation(AiConversation $conversation, string $message, bool $confirm = false): AiConversation
    {
        $user = User::query()->findOrFail($conversation->user_id);
        $context = AiAssistantContext::fromArray($conversation->context);

        if ($confirm) {
            $this->confirmPendingApprovals($conversation, $user, $context);
        } else {
            $this->processMessage($conversation, $user, $message, $context);
        }

        return $conversation->fresh('messages');
    }

    /** @deprecated */
    public function confirmPendingAction(AiConversation $conversation): AiConversation
    {
        $user = User::query()->findOrFail($conversation->user_id);
        $this->confirmPendingApprovals($conversation, $user, AiAssistantContext::fromArray($conversation->context));

        return $conversation->fresh('messages');
    }

    /** @deprecated */
    public function getPendingAction(AiConversation $conversation): ?array
    {
        $pending = $conversation->pending_approvals;

        if (! is_array($pending) || $pending === []) {
            return null;
        }

        return $pending[0] ?? null;
    }

    /** @deprecated */
    public function executeAction(string $action, array $params = []): mixed
    {
        throw new \InvalidArgumentException('Use PartnerCopilotAgent tools.');
    }

    private function isMessageHiddenFromUi(AiMessage $message): bool
    {
        return (bool) ($message->metadata['ui_hidden'] ?? false);
    }

    private function contextForConversation(AiConversation $conversation, AiAssistantContext $incoming): AiAssistantContext
    {
        return AiAssistantContext::fromArray(
            $this->entityStore->mergeConversationContext(
                $conversation->context,
                $incoming->toArray(),
            ),
        );
    }
}
