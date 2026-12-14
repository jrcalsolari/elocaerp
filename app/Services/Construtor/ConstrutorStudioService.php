<?php

namespace App\Services\Construtor;

use App\Ai\Usage\AiUsageContext;
use App\Construtor\Agents\ConstrutorBuilderAgent;
use App\Construtor\Agents\StructuredOutputNormalizer;
use App\Construtor\Api\ApiContextBuilder;
use App\Construtor\Schema\PatchApplier;
use App\Construtor\Schema\RowActionsPatchBuilder;
use App\Construtor\Schema\SchemaNormalizer;
use App\Construtor\Schema\SchemaRefinementPatchBuilder;
use App\Construtor\Validation\PageSchemaPipeline;
use App\Construtor\Validation\SchemaIntentValidator;
use App\Enums\AiUsageSource;
use App\Events\Realtime\ConstrutorMessageSent;
use App\Events\Realtime\ConstrutorStudioProgress;
use App\Jobs\Construtor\RunConstrutorAgentJob;
use App\Models\ConstrutorConversation;
use App\Models\ConstrutorMessage;
use App\Models\ConstrutorPage;
use App\Models\User;
use App\Services\Ai\Usage\AiUsageReportService;
use App\Support\Runtime\LambdaRuntime;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

class ConstrutorStudioService
{
    private const int MAX_HISTORY_MESSAGES = 20;

    /** @var array<string, mixed>|null */
    private ?array $lastDeterministicApply = null;

    public function __construct(
        private readonly ApiContextBuilder $contextBuilder,
        private readonly PageSchemaPipeline $pipeline,
        private readonly AiUsageReportService $usageReport,
        private readonly StructuredOutputNormalizer $structuredOutputNormalizer,
        private readonly SchemaIntentValidator $intentValidator,
        private readonly RowActionsPatchBuilder $rowActionsPatchBuilder,
        private readonly SchemaRefinementPatchBuilder $schemaRefinementPatchBuilder,
    ) {}

    /**
     * @param  array{action?: string|null, selected_element?: array<string, mixed>|null}  $options
     * @return array<string, mixed>
     */
    public function processMessage(ConstrutorPage $page, User $user, string $message, ?array $referenceImage = null, array $options = []): array
    {
        return AiUsageContext::scope([
            'source' => AiUsageSource::ConstrutorStudio,
            'user_id' => $user->id,
            'screen_key' => 'construtor.studio',
            'construtor_page_id' => $page->id,
        ], fn () => $this->handleMessage($page, $user, $message, $referenceImage, $options));
    }

    /**
     * @param  array{action?: string|null, selected_element?: array<string, mixed>|null}  $options
     * @return array<string, mixed>
     */
    private function handleMessage(ConstrutorPage $page, User $user, string $message, ?array $referenceImage, array $options): array
    {
        if (! $this->usageReport->withinConstrutorLimit((string) tenant('id'))) {
            return $this->errorResponse('O limite de uso de IA foi atingido para este mês. Tente novamente mais tarde.');
        }

        $runId = (string) Str::uuid7();

        if ($page->isCodegen() && ! ConstrutorAgentRunner::acquire($page->id, $runId)) {
            return [
                'assistantMessage' => 'Ainda estou trabalhando no pedido anterior desta tela. Aguarde terminar (ou clique em Parar) e envie de novo.',
                'applied' => false,
                'busy' => true,
            ];
        }

        $conversation = $this->conversationForPage($page, $user);

        ConstrutorMessage::query()->create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $message,
            'metadata' => array_filter([
                'referenceImageUrl' => $referenceImage['url'] ?? null,
                'referenceImageAnalysis' => $referenceImage['analysis'] ?? null,
                'selectedElement' => $options['selected_element'] ?? null,
            ]) ?: null,
        ]);

        $this->broadcastProgress($page, 'Analisando seu pedido');

        if ($page->isCodegen()) {
            return $this->runAgent($page, $user, $conversation, $message, [
                'run_id' => $runId,
                'action' => $options['action'] ?? null,
                'selected_element' => $options['selected_element'] ?? null,
                'reference_image' => $referenceImage['analysis'] ?? null,
                'reference_image_path' => $referenceImage['path'] ?? null,
            ]);
        }

        if ($this->intentValidator->isAlreadySatisfied($message, $page->schema)) {
            return $this->persistAssistant($page, $conversation, [
                'assistantMessage' => $this->intentValidator->alreadySatisfiedMessage($message),
                'schema' => $page->schema,
                'applied' => false,
            ]);
        }

        $schemaRefinement = $this->schemaRefinementPatchBuilder->tryApply($message, $page->schema);
        $deterministicSchema = $schemaRefinement
            ?? $this->rowActionsPatchBuilder->tryApply($message, $page->schema);

        if ($deterministicSchema !== null) {
            $validation = $this->pipeline->validate($deterministicSchema, $user, $page->required_permissions);

            if ($validation['valid']) {
                $page->schema = $deterministicSchema;
                $page->updated_by = $user->id;
                $page->save();

                return $this->persistAssistant($page, $conversation, [
                    'assistantMessage' => $schemaRefinement !== null
                        ? $this->schemaRefinementPatchBuilder->successMessage($message)
                        : $this->rowActionsPatchBuilder->successMessage($message),
                    'schema' => $deterministicSchema,
                    'applied' => true,
                ]);
            }
        }

        $context = $this->contextBuilder->build();
        $history = $this->conversationHistory($conversation);

        $this->broadcastProgress($page, 'Consultando a IA');

        try {
            $result = $this->generate($message, $page->schema, $context, $history);
        } catch (Throwable $exception) {
            Log::error('construtor.generation_failed', [
                'tenant' => tenant('id'),
                'user_id' => $user->id,
                'page_id' => $page->id,
                'error' => $exception->getMessage(),
            ]);

            return $this->persistAssistant($page, $conversation, $this->errorResponse(
                $this->humanizeGenerationFailure($exception),
            ));
        }

        if (($result['impossible'] ?? false) === true) {
            return $this->persistAssistant($page, $conversation, [
                'assistantMessage' => $this->impossibleAssistantMessage($result),
                'schema' => $page->schema,
                'applied' => false,
            ]);
        }

        $schema = $this->applyGenerationResult($page->schema, $result);
        $validation = $this->pipeline->validate($schema, $user, $page->required_permissions);

        if (! $validation['valid']) {
            try {
                $retryResult = $this->generate(
                    $this->validationRetryPrompt($message, $validation['errors']),
                    $page->schema,
                    $context,
                    $history,
                );

                if (($retryResult['impossible'] ?? false) !== true) {
                    $schema = $this->applyGenerationResult($page->schema, $retryResult);
                    $validation = $this->pipeline->validate($schema, $user, $page->required_permissions);
                    $result = $retryResult;
                }
            } catch (Throwable $exception) {
                Log::warning('construtor.validation_retry_failed', [
                    'page_id' => $page->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if (! $validation['valid']) {
            return $this->persistAssistant($page, $conversation, [
                'assistantMessage' => 'Não consegui aplicar a alteração porque o schema gerado não passou na validação da API documentada.',
                'schema' => $page->schema,
                'applied' => false,
                'errors' => $validation['errors'],
            ]);
        }

        $intentErrors = $this->intentValidator->validate($message, $schema);

        if ($intentErrors !== []) {
            try {
                $retryResult = $this->generate(
                    $this->intentRetryPrompt($message, $page->schema, $intentErrors),
                    $page->schema,
                    $context,
                    $history,
                );

                if (($retryResult['impossible'] ?? false) !== true) {
                    $schema = $this->applyGenerationResult($page->schema, $retryResult);
                    $validation = $this->pipeline->validate($schema, $user, $page->required_permissions);
                    $intentErrors = $this->intentValidator->validate($message, $schema);
                    $result = $retryResult;
                }
            } catch (Throwable $exception) {
                Log::warning('construtor.intent_retry_failed', [
                    'page_id' => $page->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($intentErrors !== []) {
            return $this->persistAssistant($page, $conversation, [
                'assistantMessage' => 'Não consegui aplicar a alteração — o schema gerado não inclui a funcionalidade pedida (ex.: coluna Ações com confirmação de exclusão).',
                'schema' => $page->schema,
                'applied' => false,
                'errors' => $intentErrors,
            ]);
        }

        if (! $this->generationWasApplied($page->schema, $schema, $result)) {
            if ($this->intentValidator->isAlreadySatisfied($message, $page->schema)) {
                return $this->persistAssistant($page, $conversation, [
                    'assistantMessage' => $this->intentValidator->alreadySatisfiedMessage($message),
                    'schema' => $page->schema,
                    'applied' => false,
                ]);
            }

            $fallbackRefinement = $this->schemaRefinementPatchBuilder->tryApply($message, $page->schema);
            $fallbackSchema = $fallbackRefinement
                ?? $this->rowActionsPatchBuilder->tryApply($message, $page->schema);

            if ($fallbackSchema !== null) {
                $fallbackValidation = $this->pipeline->validate($fallbackSchema, $user, $page->required_permissions);

                if ($fallbackValidation['valid']) {
                    $page->schema = $fallbackSchema;
                    $page->updated_by = $user->id;
                    $page->save();

                    return $this->persistAssistant($page, $conversation, [
                        'assistantMessage' => $fallbackRefinement !== null
                            ? $this->schemaRefinementPatchBuilder->successMessage($message)
                            : $this->rowActionsPatchBuilder->successMessage($message),
                        'schema' => $fallbackSchema,
                        'applied' => true,
                    ]);
                }
            }

            return $this->persistAssistant($page, $conversation, [
                'assistantMessage' => 'Não consegui aplicar a alteração — a resposta da IA não produziu mudanças válidas na tela.',
                'schema' => $page->schema,
                'applied' => false,
            ]);
        }

        if (isset($result['schema']['name'])) {
            $page->name = $result['schema']['name'];
        }

        $page->schema = $schema;
        $page->updated_by = $user->id;
        $page->save();

        return $this->persistAssistant($page, $conversation, [
            'assistantMessage' => $result['assistantMessage'] ?? 'Pronto. Atualizei a tela conforme solicitado.',
            'schema' => $schema,
            'applied' => true,
            'patch' => $result['patch'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Turno do agente com tools: na Lambda vai para a fila (resposta chega por broadcast);
     * fora dela roda no próprio request, com o progresso também ao vivo.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function runAgent(ConstrutorPage $page, User $user, ConstrutorConversation $conversation, string $message, array $options): array
    {
        $queue = (string) config('construtor.agent.queue', 'auto');

        try {
            if ($queue === 'queue' || ($queue === 'auto' && LambdaRuntime::isLambda())) {
                RunConstrutorAgentJob::dispatch($page->id, $user->id, $conversation->id, $message, $options);

                return ['queued' => true, 'run_id' => $options['run_id'], 'applied' => false];
            }
        } catch (Throwable $exception) {
            ConstrutorAgentRunner::release($page->id, $options['run_id']);

            throw $exception;
        }

        return app(ConstrutorAgentRunner::class)->run($page, $user, $conversation, $message, $options);
    }

    private function humanizeGenerationFailure(Throwable $exception): string
    {
        if ($exception instanceof RateLimitedException) {
            return 'A IA está temporariamente limitada (muitas requisições). Aguarde um minuto e envie o pedido de novo.';
        }

        if ($exception instanceof ProviderConnectionException) {
            return 'Não consegui contactar o serviço de IA agora (OpenAI). Aguarde alguns segundos e tente novamente.';
        }

        if (str_contains($exception->getMessage(), 'Could not connect to AI provider')) {
            return 'Não consegui contactar o serviço de IA agora. Aguarde alguns segundos e tente novamente.';
        }

        if (str_contains($exception->getMessage(), 'Resposta da IA sem structured output')) {
            return 'A IA respondeu em formato inválido. Tente enviar o pedido novamente.';
        }

        return 'Não consegui processar seu pedido agora. Tente novamente em instantes.';
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Message[]  $history
     * @return array<string, mixed>
     */
    private function generate(string $message, array $currentSchema, array $context, array $history = []): array
    {
        if (! filled(config('ai.providers.openai.key')) && ! ConstrutorBuilderAgent::isFaked()) {
            return [
                'assistantMessage' => 'A geração de telas por IA não está disponível. Configure OPENAI_API_KEY para usar o Construtor.',
                'impossible' => true,
                'impossibleReason' => 'IA não configurada.',
                'usage' => ['input' => 0, 'output' => 0],
            ];
        }

        $result = $this->callAgent($message, $currentSchema, $context, $history);

        if ($result === null) {
            Log::warning('construtor.structured_output_retry', ['message' => $message]);

            $result = $this->callAgent(
                $this->structuredOutputRetryPrompt($message),
                $currentSchema,
                $context,
                $history,
            );
        }

        if ($result === null) {
            return [
                'assistantMessage' => 'Não consegui interpretar a resposta da IA. Reformule o pedido ou tente novamente.',
                'impossible' => true,
                'impossibleReason' => 'Resposta estruturada inválida.',
                'usage' => ['input' => 0, 'output' => 0],
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Message[]  $history
     * @return array<string, mixed>|null
     */
    private function callAgent(string $message, array $currentSchema, array $context, array $history): ?array
    {
        $agent = new ConstrutorBuilderAgent(
            $context['context'],
            $currentSchema ?: null,
            $history,
        );

        try {
            $response = $agent->prompt($message, provider: config('construtor.provider', 'openai'), model: config('construtor.model'));
            $structured = $response instanceof StructuredAgentResponse
                ? ($response->structured ?? [])
                : [];

            if (! is_array($structured)) {
                $structured = [];
            }

            $normalized = $this->structuredOutputNormalizer->normalize($structured, $response->text ?? null);

            if ($normalized === null) {
                Log::warning('construtor.structured_output_incomplete', [
                    'structured' => $structured,
                    'text' => $response->text ?? null,
                ]);

                return null;
            }

            $normalized['assistantMessage'] = $this->resolveAssistantMessage(
                $normalized,
                $response instanceof StructuredAgentResponse ? $response : null,
            );

            return array_merge($normalized, [
                'usage' => [
                    'input' => $response->usage->inputTokens ?? 0,
                    'output' => $response->usage->outputTokens ?? 0,
                ],
            ]);
        } catch (\JsonException $exception) {
            Log::warning('construtor.schema_json_invalid', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    private function structuredOutputRetryPrompt(string $originalMessage): string
    {
        return <<<PROMPT
A resposta anterior não veio no formato estruturado esperado.

Pedido do usuário:
{$originalMessage}

Retorne mode, impossible, assistantMessage e schemaJson (create) ou patchJson (patch) como strings JSON válidas.
Use apenas endpoints do catálogo API e componentes Construtor permitidos.
PROMPT;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function resolveAssistantMessage(array $result, ?StructuredAgentResponse $response): string
    {
        $message = $result['assistantMessage'] ?? null;

        if (is_string($message) && $message !== '' && ! str_starts_with(trim($message), '{')) {
            return $this->polishAssistantMessage($message, $result);
        }

        $schema = is_array($result['schema'] ?? null) ? $result['schema'] : null;
        $pageName = $schema['name'] ?? 'sua tela';

        $resolved = match ($result['mode'] ?? '') {
            'create' => "Criei a tela \"{$pageName}\" conforme solicitado.",
            'patch' => 'Atualizei a tela conforme solicitado.',
            'explain' => $result['impossibleReason'] ?? 'Posso ajudar a ajustar a tela — descreva o que deseja mudar.',
            default => filled($response?->text) && ! str_starts_with(trim($response->text), '{')
                ? $response->text
                : 'Pronto. Atualizei a tela conforme solicitado.',
        };

        return $this->polishAssistantMessage($resolved, $result);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function polishAssistantMessage(string $message, array $result): string
    {
        $clean = trim($message);
        $clean = preg_replace('/\b(posso montar essa tela agora\?)(?:\s*\1)+/iu', '$1', $clean) ?? $clean;
        $clean = preg_replace('/\b(quer que eu continue\?|deseja que eu continue\?)(?:\s*\1)+/iu', '$1', $clean) ?? $clean;
        $clean = preg_replace('/\n{3,}/', "\n\n", $clean) ?? $clean;

        if (($result['mode'] ?? null) === 'patch' && preg_match('/\b(posso montar|quer que eu continue|confirma para continuar)\b/iu', $clean) === 1) {
            $clean = preg_replace('/\b(posso montar|quer que eu continue|confirma para continuar)[^.!?]*[.!?]?/iu', '', $clean) ?? $clean;
            $clean = trim($clean);
        }

        return $clean !== '' ? $clean : 'Atualizei a tela conforme solicitado.';
    }

    /**
     * @param  array<string, mixed>  $currentSchema
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function applyGenerationResult(array $currentSchema, array $result): array
    {
        $schema = $currentSchema;

        if (($result['mode'] ?? '') === 'create' && isset($result['schema']) && is_array($result['schema'])) {
            $schema = SchemaNormalizer::normalize($result['schema']);
        }

        if (($result['mode'] ?? '') === 'patch' && isset($result['patch']) && is_array($result['patch'])) {
            $schema = SchemaNormalizer::normalize(PatchApplier::apply($schema, $result['patch']));
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function impossibleAssistantMessage(array $result): string
    {
        $reason = $result['impossibleReason'] ?? null;

        if (filled($reason) && ! $this->isTechnicalImpossibleReason((string) $reason)) {
            return (string) $reason;
        }

        $message = $result['assistantMessage'] ?? null;

        if (is_string($message) && $message !== '' && ! $this->soundsLikeSuccessfulApply($message)) {
            return $message;
        }

        return filled($reason)
            ? 'Não consegui interpretar a resposta da IA. Reformule o pedido ou tente novamente.'
            : 'Ainda não consigo criar essa tela com os dados disponíveis no ERP hoje.';
    }

    private function isTechnicalImpossibleReason(string $reason): bool
    {
        return str_contains(mb_strtolower($reason), 'resposta estruturada inválida')
            || str_contains(mb_strtolower($reason), 'structured output');
    }

    private function soundsLikeSuccessfulApply(string $message): bool
    {
        return (bool) preg_match('/\b(pronto|criei|atualizei|apliquei|montei|adicionei)\b/iu', $message);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $result
     */
    private function generationWasApplied(array $before, array $after, array $result): bool
    {
        $mode = $result['mode'] ?? '';

        if ($mode === 'explain') {
            return false;
        }

        if ($mode === 'create') {
            return count($after['layout']['components'] ?? []) > 0
                && json_encode($before) !== json_encode($after);
        }

        if ($mode === 'patch') {
            $operations = $result['patch']['operations'] ?? [];

            if (! is_array($operations) || $operations === []) {
                return false;
            }

            return json_encode($before) !== json_encode($after);
        }

        return json_encode($before) !== json_encode($after);
    }

    /**
     * @param  array<int, string>  $errors
     */
    private function validationRetryPrompt(string $originalMessage, array $errors): string
    {
        $encodedErrors = json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return <<<PROMPT
Corrija o schema da tela para passar na validação de segurança e no catálogo API.

Pedido original do usuário:
{$originalMessage}

Erros encontrados:
{$encodedErrors}

Consulte o guia de domínios: paths `/api/v1/partners/{leads|clients|suppliers|carriers|employees|representatives}`, `/api/v1/products`, `/api/v1/commercial-documents`, `/api/v1/financial-titles`.
Produtos usam `sale_price` (não `price`). Parceiros POST mínimo: type + name.
Coluna de ações na tabela: use patch `{ "action": "appendColumn", "id": "<table-id>", "column": { "type": "actions", ... } }` ou update com array `columns` completo.
Confirmação antes de excluir: `"confirm": "texto"` dentro de `action` do botão delete, ou patch `updateRowAction` no actionId existente.
Editar na linha: `editRow` + campo oculto `form.id` no form. Nunca impossible=true para isso.

Gere um schema v2 válido (mode=create ou patch) usando apenas endpoints e componentes permitidos.
PROMPT;
    }

    /**
     * @param  array<string, mixed>  $currentSchema
     * @param  list<string>  $errors
     */
    private function intentRetryPrompt(string $originalMessage, array $currentSchema, array $errors): string
    {
        $encodedSchema = json_encode($currentSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $encodedErrors = json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return <<<PROMPT
O schema gerado não atende ao pedido do usuário.

Pedido original:
{$originalMessage}

Problemas:
{$encodedErrors}

Schema atual (preserve ids existentes, prefira mode=patch):
{$encodedSchema}

Para confirmação ao excluir lead, use patch com appendColumn (se não houver coluna Ações) OU updateRowAction:
```json
{
  "operations": [
    {
      "action": "appendColumn",
      "id": "table-leads",
      "column": {
        "type": "actions",
        "label": "Ações",
        "actions": [
          {
            "id": "edit-lead",
            "label": "Editar",
            "variant": "secondary",
            "action": { "type": "editRow", "uiKey": "showLeadForm", "fields": ["id", "name", "document", "email", "phone"] }
          },
          {
            "id": "delete-lead",
            "label": "Excluir",
            "variant": "secondary",
            "action": {
              "type": "api",
              "confirm": "Deseja realmente excluir este lead?",
              "api": { "method": "DELETE", "path": "/api/v1/partners/leads/{{row.id}}" }
            }
          }
        ]
      }
    }
  ]
}
```

Se a coluna Ações já existir, use updateRowAction no actionId delete-lead para definir action.confirm.
Nunca diga que aplicou se o preview não terá botão Excluir com confirmação.
PROMPT;
    }

    /**
     * @return Message[]
     */
    private function conversationHistory(ConstrutorConversation $conversation): array
    {
        return ConstrutorMessage::query()
            ->where('conversation_id', $conversation->id)
            ->orderBy('created_at')
            ->get()
            ->slice(0, -1)
            ->take(-self::MAX_HISTORY_MESSAGES)
            ->map(fn (ConstrutorMessage $entry) => new Message($entry->role, $this->messageContentForAgent($entry)))
            ->values()
            ->all();
    }

    private function messageContentForAgent(ConstrutorMessage $entry): string
    {
        $content = (string) $entry->content;
        $metadata = is_array($entry->metadata) ? $entry->metadata : [];

        if ($entry->role !== 'user') {
            return $content;
        }

        $referenceUrl = trim((string) ($metadata['referenceImageUrl'] ?? ''));
        $referenceAnalysis = trim((string) ($metadata['referenceImageAnalysis'] ?? ''));

        if ($referenceUrl === '' && $referenceAnalysis === '') {
            return $content;
        }

        $suffix = "\n\n[Referência visual do usuário]";

        if ($referenceAnalysis !== '') {
            $suffix .= "\nResumo: {$referenceAnalysis}";
        }

        if ($referenceUrl !== '') {
            $suffix .= "\nURL: {$referenceUrl}";
        }

        return $content.$suffix;
    }

    private function conversationForPage(ConstrutorPage $page, User $user): ConstrutorConversation
    {
        return ConstrutorConversation::query()->firstOrCreate(
            ['page_id' => $page->id],
            ['user_id' => $user->id, 'status' => 'active'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function persistAssistant(ConstrutorPage $page, ConstrutorConversation $conversation, array $payload): array
    {
        $assistant = ConstrutorMessage::query()->create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $payload['assistantMessage'] ?? '',
            'metadata' => [
                'applied' => $payload['applied'] ?? false,
                'errors' => $payload['errors'] ?? [],
                'planMarkdown' => $payload['planMarkdown'] ?? null,
                'planTechnicalMarkdown' => $payload['planTechnicalMarkdown'] ?? null,
                'planPreviewImageUrl' => $payload['planPreviewImageUrl'] ?? null,
                'render_mode' => $payload['render_mode'] ?? null,
                'mode' => $payload['mode'] ?? null,
                'awaitingConfirmation' => $payload['awaitingConfirmation'] ?? false,
            ],
        ]);

        $this->broadcastMessage($page, $assistant);

        return $payload;
    }

    private function broadcastProgress(ConstrutorPage $page, string $label): void
    {
        if (! tenancy()->initialized || ! tenant('id')) {
            return;
        }

        try {
            ConstrutorStudioProgress::dispatch(tenant('id'), $page->id, $label);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function broadcastMessage(ConstrutorPage $page, ConstrutorMessage $message): void
    {
        if (! tenancy()->initialized || ! tenant('id')) {
            return;
        }

        try {
            ConstrutorMessageSent::dispatch(tenant('id'), $page->id, $message);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResponse(string $message): array
    {
        return [
            'assistantMessage' => $message,
            'applied' => false,
            'schema' => null,
        ];
    }

    public function createPage(User $user, ?string $name = null): ConstrutorPage
    {
        $title = $name ?: 'Nova tela';

        return ConstrutorPage::query()->create([
            'name' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(4)),
            'description' => null,
            'icon' => 'table',
            'schema' => $this->emptySchema($title),
            'render_mode' => config('construtor.default_render_mode', 'codegen'),
            'status' => 'draft',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySchema(string $name): array
    {
        return [
            'name' => $name,
            'description' => '',
            'layout' => [
                'type' => 'page',
                'id' => 'page-root',
                'components' => [],
            ],
        ];
    }
}
