<?php

namespace App\Services\PrintLayouts;

use App\Ai\Agents\PrintLayoutCopilotAgent;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Enums\PrintDocumentType;
use App\Events\Realtime\AiMessageSent;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\PrintLayout;
use App\Models\User;
use App\Services\CustomField\CustomFieldService;
use App\Support\PrintLayouts\PrintLayoutDesignHealer;
use App\Support\PrintLayouts\PrintLayoutDesignNormalizer;
use App\Support\PrintLayouts\PrintLayoutDesignPatchApplier;
use App\Support\PrintLayouts\PrintLayoutDesignValidator;
use App\Support\PrintLayouts\PrintLayoutFieldCatalog;
use App\Support\PrintLayouts\PrintLayoutPresets;
use App\Support\PrintLayouts\PrintLayoutStructuredNormalizer;
use App\Support\PrintLayouts\PrintLayoutStudioLocalMutator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\StructuredAgentResponse;

class PrintLayoutStudioChatService
{
    private const int MAX_HISTORY_MESSAGES = 20;

    public function __construct(
        private readonly CustomFieldService $customFields,
    ) {}

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $selection
     * @return array<string, mixed>
     */
    public function processMessage(
        PrintLayout $layout,
        User $user,
        string $message,
        array $design,
        array $selection = [],
        ?string $conversationId = null,
    ): array {
        $conversation = $this->resolveConversation($layout, $user, $conversationId);
        $currentDesign = PrintLayoutDesignNormalizer::normalize($design);
        $history = $this->conversationHistory($conversation);

        $this->addMessage($conversation, 'user', $message);
        $this->refreshTitle($conversation, $message);

        $catalog = $this->catalogContext($layout);
        $allowedKeys = PrintLayoutFieldCatalog::allowedKeys(
            $layout->document_type,
            PrintLayoutFieldCatalog::customFieldsForType($layout->document_type, $this->customFields),
        );
        $allowedSources = array_column(
            PrintLayoutFieldCatalog::tableSourcesForType($layout->document_type),
            'key',
        );

        $localResult = PrintLayoutStudioLocalMutator::tryMutate($message, $currentDesign, $layout->document_type);
        if ($localResult !== null) {
            if (($localResult['applied'] ?? false) && is_array($localResult['design'] ?? null)) {
                $healed = PrintLayoutDesignHealer::heal($localResult['design'], $allowedKeys, $allowedSources);
                $localResult['design'] = $healed['design'];
                $localResult['errors'] = array_values(array_unique(array_merge(
                    is_array($localResult['errors'] ?? null) ? $localResult['errors'] : [],
                    $healed['warnings'],
                )));
            }

            return $this->persistAssistant($conversation, $localResult);
        }

        if (! filled(config('ai.providers.openai.key')) && ! PrintLayoutCopilotAgent::isFaked()) {
            return $this->persistAssistant($conversation, [
                'assistantMessage' => 'A assistência por IA não está disponível. Configure OPENAI_API_KEY para usar o assistente de layouts.',
                'applied' => false,
                'design' => $currentDesign,
                'errors' => ['IA não configurada.'],
            ]);
        }

        $wantsVisualRedesign = self::isVisualRedesignRequest($message);
        $promptMessage = $wantsVisualRedesign
            ? $message."\n\n[OBRIGATÓRIO] Este pedido é redesign visual. Responda mode=replace com designJson completo (box, columns, banner, headerBand). Proibido mode=explain, proibido dizer que já está bom, proibido patch vazio."
            : $message."\n\n[OBRIGATÓRIO] Execute a mudança pedida no design. Use mode=patch com operations reais (afterBlockId/parentId/update_block/add_block/…). Proibido mode=explain salvo se o campo não existir no catálogo. Proibido patch vazio.";

        try {
            $result = $this->generate($promptMessage, $currentDesign, $catalog, $selection, $history);
        } catch (\Throwable $exception) {
            Log::error('print_layout.studio_chat_failed', [
                'tenant' => tenant('id'),
                'user_id' => $user->id,
                'layout_id' => $layout->id,
                'error' => $exception->getMessage(),
            ]);

            return $this->persistAssistant($conversation, [
                'assistantMessage' => 'Não consegui processar seu pedido agora. Tente novamente em instantes.',
                'applied' => false,
                'design' => $currentDesign,
                'errors' => [$exception->getMessage()],
            ]);
        }

        // Retry só quando a IA não mutou o design. Não retentar recusa de catálogo (impossible=true).
        $isCatalogRefusal = ($result['impossible'] ?? false) === true;
        if (! $isCatalogRefusal && $this->isNoopOrExplainResult($result, $currentDesign)) {
            $retryHint = $wantsVisualRedesign
                ? "\n\n[RETRY] A resposta anterior não redesenhou. Entregue mode=replace + designJson agora."
                : "\n\n[RETRY] A resposta anterior não alterou o design. Entregue mode=patch com operations que mudem o canvas (use o índice de ids).";

            try {
                $result = $this->generate(
                    $promptMessage.$retryHint,
                    $currentDesign,
                    $catalog,
                    $selection,
                    $history,
                    ['A alteração pedida precisa ser aplicada no design. Patch/replace vazio não é aceitável se o campo existe no catálogo.'],
                );
            } catch (\Throwable $exception) {
                Log::warning('print_layout.studio_chat_retry_failed', [
                    'layout_id' => $layout->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if (($result['impossible'] ?? false) === true || ($result['mode'] ?? '') === 'explain') {
            if ($wantsVisualRedesign) {
                return $this->persistVisualFallback(
                    $conversation,
                    $layout,
                    $currentDesign,
                    $allowedKeys,
                    $allowedSources,
                );
            }

            return $this->persistAssistant($conversation, [
                'assistantMessage' => $this->resolveExplainMessage($result),
                'applied' => false,
                'design' => $currentDesign,
                'errors' => array_filter([(string) ($result['impossibleReason'] ?? '')]),
            ]);
        }

        [$nextDesign, $warnings, $errors] = $this->finalizeDesign(
            $currentDesign,
            $result,
            $layout->document_type,
            $allowedKeys,
            $allowedSources,
        );

        if ($errors !== []) {
            try {
                $retry = $this->generate(
                    $promptMessage,
                    $currentDesign,
                    $catalog,
                    $selection,
                    $history,
                    $errors,
                );

                if (($retry['impossible'] ?? false) !== true && ($retry['mode'] ?? '') !== 'explain') {
                    [$nextDesign, $warnings, $errors] = $this->finalizeDesign(
                        $currentDesign,
                        $retry,
                        $layout->document_type,
                        $allowedKeys,
                        $allowedSources,
                    );
                    $result = $retry;
                }
            } catch (\Throwable $exception) {
                Log::warning('print_layout.studio_chat_retry_failed', [
                    'layout_id' => $layout->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($errors !== []) {
            if ($wantsVisualRedesign) {
                return $this->persistVisualFallback(
                    $conversation,
                    $layout,
                    $currentDesign,
                    $allowedKeys,
                    $allowedSources,
                );
            }

            return $this->persistAssistant($conversation, [
                'assistantMessage' => 'Tentei aplicar a melhoria, mas ainda restaram inconsistências no layout. Reformule o pedido com um pouco mais de detalhe.',
                'applied' => false,
                'design' => $currentDesign,
                'errors' => $errors,
            ]);
        }

        $applied = json_encode($currentDesign) !== json_encode($nextDesign);

        if (! $applied && $wantsVisualRedesign) {
            return $this->persistVisualFallback(
                $conversation,
                $layout,
                $currentDesign,
                $allowedKeys,
                $allowedSources,
            );
        }

        return $this->persistAssistant($conversation, [
            'assistantMessage' => $this->resolveSuccessMessage($result, $applied),
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => $warnings,
        ]);
    }

    public function contextKey(PrintLayout $layout): string
    {
        return 'print_layouts.'.$layout->id;
    }

    public function findOrCreateConversation(PrintLayout $layout, User $user): AiConversation
    {
        $contextKey = $this->contextKey($layout);

        $conversation = AiConversation::query()
            ->where('user_id', $user->id)
            ->where('context_key', $contextKey)
            ->where('status', 'active')
            ->latest()
            ->first();

        if ($conversation) {
            return $conversation;
        }

        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'Layout: '.$layout->name,
            'context_key' => $contextKey,
            'context' => [
                'print_layout_id' => $layout->id,
                'route' => 'settings.print-layouts.studio',
            ],
            'status' => 'active',
        ]);
    }

    public function createConversation(PrintLayout $layout, User $user): AiConversation
    {
        $contextKey = $this->contextKey($layout);

        AiConversation::query()
            ->where('user_id', $user->id)
            ->where('context_key', $contextKey)
            ->where('status', 'active')
            ->update(['status' => 'archived']);

        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'Layout: '.$layout->name,
            'context_key' => $contextKey,
            'context' => [
                'print_layout_id' => $layout->id,
                'route' => 'settings.print-layouts.studio',
            ],
            'status' => 'active',
            'pending_approvals' => null,
        ]);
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
            'title' => $conversation->title,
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

    /**
     * @return array<string, mixed>
     */
    public function serializeConversationSummary(AiConversation $conversation): array
    {
        $lastMessage = $conversation->relationLoaded('messages')
            ? $conversation->messages->sortByDesc('created_at')->first()
            : $conversation->messages()->latest()->first();

        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'status' => $conversation->status,
            'updated_at' => $conversation->updated_at?->toIso8601String(),
            'preview' => $lastMessage?->content ? Str::limit($lastMessage->content, 90) : null,
            'message_count' => $conversation->messages_count ?? $conversation->messages()->count(),
        ];
    }

    private function resolveConversation(PrintLayout $layout, User $user, ?string $conversationId): AiConversation
    {
        if ($conversationId) {
            $conversation = AiConversation::query()
                ->where('user_id', $user->id)
                ->where('context_key', $this->contextKey($layout))
                ->findOrFail($conversationId);

            return $conversation;
        }

        return $this->findOrCreateConversation($layout, $user);
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogContext(PrintLayout $layout): array
    {
        $extra = PrintLayoutFieldCatalog::customFieldsForType($layout->document_type, $this->customFields);

        return [
            'document_type' => $layout->document_type->value,
            'document_type_label' => $layout->document_type->label(),
            'layout_name' => $layout->name,
            'fields' => PrintLayoutFieldCatalog::forType($layout->document_type, $extra),
            'table_sources' => PrintLayoutFieldCatalog::tableSourcesForType($layout->document_type),
            'table_fields' => PrintLayoutFieldCatalog::tableCatalogForType($layout->document_type),
            'studio_actions' => [
                'add_block', 'remove_block', 'duplicate_block', 'update_block', 'move_block',
                'set_page', 'replace_region_blocks', 'clear_region', 'restyle_region', 'apply_theme',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $currentDesign
     * @param  array<string, mixed>  $catalog
     * @param  array<string, mixed>  $selection
     * @param  Message[]  $history
     * @param  list<string>  $validationErrors
     * @return array<string, mixed>
     */
    private function generate(
        string $message,
        array $currentDesign,
        array $catalog,
        array $selection,
        array $history,
        array $validationErrors = [],
    ): array {
        $agent = new PrintLayoutCopilotAgent(
            $catalog,
            $currentDesign,
            $selection !== [] ? $selection : null,
            $history,
            $validationErrors,
        );

        $response = AiUsageContext::scope(
            ['source' => AiUsageSource::PrintLayout, 'screen_key' => 'print-layouts.studio'],
            fn () => $agent->prompt(
                $message,
                provider: config('ai_assistant.provider', 'openai'),
                model: config('ai_assistant.model'),
                timeout: config('ai_assistant.timeout', 120),
            ),
        );

        $structured = $response instanceof StructuredAgentResponse
            ? ($response->structured ?? [])
            : [];

        if (! is_array($structured)) {
            $structured = [];
        }

        $text = $response->text ?? null;
        $normalized = PrintLayoutStructuredNormalizer::normalize($structured, is_string($text) ? $text : null);

        if ($normalized === null) {
            Log::warning('print_layout.studio_chat_invalid_structured', [
                'layout_keys' => array_keys($structured),
                'text_preview' => is_string($text) ? Str::limit($text, 400) : null,
            ]);

            return [
                'assistantMessage' => 'Não consegui interpretar a resposta da IA. Reformule o pedido.',
                'mode' => 'explain',
                'impossible' => true,
                'impossibleReason' => 'Resposta estruturada inválida.',
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $currentDesign
     * @param  array<string, mixed>  $result
     * @param  list<string>  $allowedKeys
     * @param  list<string>  $allowedSources
     * @return array{0: array<string, mixed>, 1: list<string>, 2: list<string>}
     */
    private function finalizeDesign(
        array $currentDesign,
        array $result,
        PrintDocumentType $documentType,
        array $allowedKeys,
        array $allowedSources,
    ): array {
        $nextDesign = $this->applyGenerationResult($currentDesign, $result);
        $healed = PrintLayoutDesignHealer::heal($nextDesign, $allowedKeys, $allowedSources);
        $nextDesign = $healed['design'];
        $errors = PrintLayoutDesignValidator::errors(
            $nextDesign,
            $documentType,
            $allowedKeys,
            $allowedSources,
        );

        return [$nextDesign, $healed['warnings'], $errors];
    }

    /**
     * @param  array<string, mixed>  $currentDesign
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function applyGenerationResult(array $currentDesign, array $result): array
    {
        $mode = $result['mode'] ?? '';

        if ($mode === 'replace' && is_array($result['design'] ?? null)) {
            return PrintLayoutDesignNormalizer::normalize($result['design']);
        }

        if ($mode === 'patch' && is_array($result['patch'] ?? null)) {
            return PrintLayoutDesignNormalizer::normalize(
                PrintLayoutDesignPatchApplier::apply($currentDesign, $result['patch']),
            );
        }

        return $currentDesign;
    }

    public static function isRemoveWatermarkRequest(string $message): bool
    {
        return PrintLayoutStudioLocalMutator::isRemoveWatermarkRequest($message);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function resolveExplainMessage(array $result): string
    {
        if (filled($result['impossibleReason'] ?? null)) {
            return (string) $result['impossibleReason'];
        }

        $message = $result['assistantMessage'] ?? null;

        if (is_string($message) && $message !== '') {
            return $message;
        }

        return 'Não consigo fazer esse ajuste com os campos disponíveis neste tipo de documento.';
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function resolveSuccessMessage(array $result, bool $applied): string
    {
        $message = $result['assistantMessage'] ?? null;

        if (! $applied) {
            if (is_string($message) && $message !== '' && ! str_starts_with(trim($message), '{')
                && ! self::looksLikeAlreadyFineMessage($message)) {
                return 'Não consegui aplicar a alteração no layout. '.$message;
            }

            return 'Não consegui aplicar a alteração no layout. Tente descrever o que deve mudar ou reformule o pedido.';
        }

        if (is_string($message) && $message !== '' && ! str_starts_with(trim($message), '{')) {
            return $message;
        }

        return 'Atualizei o layout conforme solicitado. Salve para persistir.';
    }

    public static function isVisualRedesignRequest(string $message): bool
    {
        $normalized = Str::lower(Str::ascii($message));

        $needles = [
            'bonito', 'bonita', 'moderno', 'moderna', 'elegante', 'elegancia',
            'modernize', 'modernizar', 'enterprise', 'espetacular',
            'redesenhe', 'redesenhar', 'deixe bonito', 'deixe moderno',
            'mais bonito', 'mais moderno', 'sofisticado', 'premium', 'corporativo',
            'cara profissional', 'layout profissional', 'visual enterprise',
        ];

        foreach ($needles as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $currentDesign
     */
    private function isNoopOrExplainResult(array $result, array $currentDesign): bool
    {
        if (($result['impossible'] ?? false) === true || ($result['mode'] ?? '') === 'explain') {
            return true;
        }

        $mode = $result['mode'] ?? '';

        if ($mode === 'replace' && ! is_array($result['design'] ?? null)) {
            return true;
        }

        if ($mode === 'patch') {
            $ops = $result['patch']['operations'] ?? null;

            if (! is_array($ops) || $ops === []) {
                return true;
            }
        }

        $next = $this->applyGenerationResult($currentDesign, $result);

        return json_encode($currentDesign) === json_encode(PrintLayoutDesignNormalizer::normalize($next));
    }

    /**
     * @param  array<string, mixed>  $currentDesign
     * @param  list<string>  $allowedKeys
     * @param  list<string>  $allowedSources
     * @return array<string, mixed>
     */
    private function persistVisualFallback(
        AiConversation $conversation,
        PrintLayout $layout,
        array $currentDesign,
        array $allowedKeys,
        array $allowedSources,
    ): array {
        $themePatch = [
            'operations' => [
                [
                    'action' => 'set_page',
                    'page' => [
                        'headerBand' => ['fill' => '#0f172a', 'heightMm' => 6],
                        'footerBand' => ['fill' => '#0f172a', 'heightMm' => 4],
                        'margin' => ['topMm' => 16, 'rightMm' => 14, 'bottomMm' => 16, 'leftMm' => 14],
                    ],
                ],
                [
                    'action' => 'apply_theme',
                    'theme' => [
                        'primaryColor' => '#0f172a',
                        'mutedColor' => '#64748b',
                        'textColor' => '#0f172a',
                        'fontFamily' => 'Arial',
                        'accentHeaderBg' => '#e2e8f0',
                        'dividerColor' => '#cbd5e1',
                        'tableZebra' => true,
                        'compact' => false,
                    ],
                ],
            ],
        ];

        $nextDesign = PrintLayoutDesignNormalizer::normalize(
            PrintLayoutDesignPatchApplier::apply($currentDesign, $themePatch),
        );
        $healed = PrintLayoutDesignHealer::heal($nextDesign, $allowedKeys, $allowedSources);
        $nextDesign = $healed['design'];
        $warnings = $healed['warnings'];

        if (json_encode($currentDesign) === json_encode($nextDesign)) {
            $fallback = PrintLayoutPresets::for($layout->document_type);
            $healed = PrintLayoutDesignHealer::heal($fallback, $allowedKeys, $allowedSources);
            $nextDesign = $healed['design'];
            $warnings = $healed['warnings'];
        }

        $errors = PrintLayoutDesignValidator::errors(
            $nextDesign,
            $layout->document_type,
            $allowedKeys,
            $allowedSources,
        );

        if ($errors !== []) {
            return $this->persistAssistant($conversation, [
                'assistantMessage' => 'Não consegui redesenhar o layout agora. Tente novamente em instantes.',
                'applied' => false,
                'design' => $currentDesign,
                'errors' => $errors,
            ]);
        }

        $applied = json_encode($currentDesign) !== json_encode($nextDesign);

        return $this->persistAssistant($conversation, [
            'assistantMessage' => $applied
                ? 'Apliquei visual moderno (faixas, tipografia e hierarquia) preservando a estrutura do layout. Salve para persistir.'
                : 'O layout já está com o visual aplicado; peça um detalhe específico (ex.: “centralize o título” ou “adicione banner no cliente”).',
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => $warnings,
        ]);
    }

    private static function looksLikeAlreadyFineMessage(string $message): bool
    {
        $normalized = Str::lower(Str::ascii($message));

        return str_contains($normalized, 'ja estava')
            || str_contains($normalized, 'nao precisei')
            || str_contains($normalized, 'ja esta bom')
            || str_contains($normalized, 'ja esta como')
            || str_contains($normalized, 'sem alteracoes');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function persistAssistant(AiConversation $conversation, array $payload): array
    {
        $assistant = $this->addMessage(
            $conversation,
            'assistant',
            (string) ($payload['assistantMessage'] ?? ''),
            null,
            [
                'applied' => (bool) ($payload['applied'] ?? false),
                'errors' => $payload['errors'] ?? [],
            ],
        );

        $this->broadcastMessage($conversation, $assistant);

        return [
            'assistantMessage' => $payload['assistantMessage'] ?? '',
            'applied' => (bool) ($payload['applied'] ?? false),
            'design' => $payload['design'] ?? null,
            'errors' => $payload['errors'] ?? [],
            'conversation' => $this->serializeConversation($conversation->fresh('messages')),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $actions
     * @param  array<string, mixed>|null  $metadata
     */
    private function addMessage(
        AiConversation $conversation,
        string $role,
        string $content,
        ?array $actions = null,
        ?array $metadata = null,
    ): AiMessage {
        $message = AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => $role,
            'content' => $content,
            'actions' => $actions,
            'metadata' => $metadata,
        ]);

        $conversation->touch();

        return $message;
    }

    private function refreshTitle(AiConversation $conversation, string $message): void
    {
        if ($conversation->title && ! str_starts_with($conversation->title, 'Layout:') && $conversation->title !== 'Nova conversa') {
            return;
        }

        $conversation->update([
            'title' => Str::limit(trim($message), 60),
        ]);
    }

    /**
     * @return Message[]
     */
    private function conversationHistory(AiConversation $conversation): array
    {
        return $conversation->messages()
            ->latest('id')
            ->limit(self::MAX_HISTORY_MESSAGES)
            ->get()
            ->sortBy('id')
            ->values()
            ->map(fn (AiMessage $entry) => new Message($entry->role, $entry->content))
            ->all();
    }

    private function broadcastMessage(AiConversation $conversation, AiMessage $message): void
    {
        if (! tenancy()->initialized || ! tenant('id')) {
            return;
        }

        AiMessageSent::dispatch(tenant('id'), $conversation->uuid, $message);
    }
}
