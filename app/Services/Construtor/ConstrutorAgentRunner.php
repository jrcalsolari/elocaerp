<?php

declare(strict_types=1);

namespace App\Services\Construtor;

use App\Construtor\Agents\ConstrutorAgent;
use App\Construtor\Codegen\PageFileSyncService;
use App\Construtor\Runtime\AgentRun;
use App\Construtor\Runtime\AgentRunCancelled;
use App\Construtor\Runtime\PageDraft;
use App\Construtor\Runtime\PageVerifier;
use App\Construtor\Runtime\PreviewErrorStore;
use App\Construtor\Schema\SchemaApplyService;
use App\Enums\ConstrutorRenderMode;
use App\Events\Realtime\ConstrutorMessageSent;
use App\Models\ConstrutorConversation;
use App\Models\ConstrutorMessage;
use App\Models\ConstrutorPage;
use App\Models\ConstrutorPageFile;
use App\Models\User;
use App\Support\Runtime\LambdaRuntime;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Messages\Message;
use Throwable;

/**
 * Executa um turno do agente do Construtor.
 *
 * Modo plano para tela nova (o agente propõe um plano estruturado com prévia); construção quando o
 * plano é aprovado ou a tela já existe. Edições ficam num rascunho e só viram arquivos da página
 * (com nova versão) depois de passar na verificação; sem verificação, nada muda no preview.
 */
class ConstrutorAgentRunner
{
    private const HISTORY_MESSAGES = 16;

    /**
     * Marca a tela como ocupada por um turno do agente; dois turnos simultâneos na mesma tela
     * sobrescreveriam as edições um do outro.
     */
    public static function acquire(string $pageId, string $runId): bool
    {
        return Cache::add(self::lockKey($pageId), $runId, max(300, (int) config('construtor.agent.timeout', 240) * 3 + 120));
    }

    public static function release(string $pageId, string $runId): void
    {
        if (Cache::get(self::lockKey($pageId)) === $runId) {
            Cache::forget(self::lockKey($pageId));
        }
    }

    public static function busy(string $pageId): bool
    {
        return Cache::has(self::lockKey($pageId));
    }

    private static function lockKey(string $pageId): string
    {
        return 'construtor:agent-busy:'.(tenant('id') ?? 'central').':'.$pageId;
    }

    public function __construct(
        private readonly PageVerifier $verifier,
        private readonly ConstrutorVersionService $versions,
        private readonly PageFileSyncService $fileSync,
        private readonly UsageRecorder $usage,
        private readonly SchemaApplyService $schema,
    ) {}

    /**
     * @param  array{action?: string|null, selected_element?: array<string, mixed>|null, reference_image?: string|null, reference_image_path?: string|null, run_id?: string|null}  $options
     * @return array<string, mixed> payload salvo na mensagem do assistente
     */
    public function run(ConstrutorPage $page, User $user, ConstrutorConversation $conversation, string $message, array $options = []): array
    {
        Auth::setUser($user);
        $runId = (string) ($options['run_id'] ?? Str::uuid7());
        $draft = new PageDraft($page->id, $this->storedFiles($page));
        $pendingPlan = $this->pendingPlan($conversation);
        $wantsBuild = ($options['action'] ?? null) === 'build';
        $mode = $wantsBuild || $draft->listing() !== [] ? AgentRun::MODE_BUILD : AgentRun::MODE_PLAN;
        $turnContext = [
            'approved_plan' => $wantsBuild ? $pendingPlan : null,
            'selected_element' => $options['selected_element'] ?? null,
            'reference_image' => $options['reference_image'] ?? null,
        ];

        $startedAt = microtime(true);
        $attachments = $this->attachments($options['reference_image_path'] ?? null);

        try {
            $run = new AgentRun($runId, $page, $user, $draft, $mode);
            [$text, $usage] = $this->prompt($run, $conversation, $message, $turnContext, $attachments);

            if ($run->isPlanMode() && $run->buildRequested()) {
                $run = new AgentRun($runId, $page, $user, $draft, AgentRun::MODE_BUILD);
                $turnContext['approved_plan'] = $pendingPlan;
                [$text, $buildUsage] = $this->prompt($run, $conversation, $message, $turnContext, $attachments);
                $usage = $this->sumUsage($usage, $buildUsage);
            }

            $proposedPlanOnly = $run->plan() !== null && ! $run->draft->isDirty();

            if (! $run->isPlanMode() && ! $proposedPlanOnly) {
                [$text, $fixUsage] = $this->repairUntilValid($run, $conversation, $message, $turnContext, $text);
                $usage = $this->sumUsage($usage, $fixUsage);
            }

            $payload = $run->isPlanMode() || $proposedPlanOnly
                ? $this->planPayload($run, $text)
                : $this->buildPayload($run, $text, $message);

            $this->recordUsage($page, $user, $usage, 'success', $startedAt);
            $this->recordSubagentUsage($page, $user, $run);
        } catch (AgentRunCancelled) {
            $this->recordSubagentUsage($page, $user, $run ?? null);
            $payload = ['assistantMessage' => 'Geração cancelada. Nada foi alterado na tela.', 'applied' => false, 'mode' => 'build'];
        } catch (Throwable $exception) {
            report($exception);
            Log::error('construtor.agent_failed', ['page_id' => $page->id, 'error' => $exception->getMessage()]);
            $this->recordUsage($page, $user, ['input' => 0, 'output' => 0], 'error', $startedAt);
            $this->recordSubagentUsage($page, $user, $run ?? null);
            $payload = [
                'assistantMessage' => $this->humanize($exception),
                'applied' => false,
                'errors' => [$exception->getMessage()],
                'mode' => $mode,
            ];
        }

        $payload['run_id'] = $runId;
        $payload['steps'] = isset($run) ? $run->steps() : [];

        try {
            return $this->persist($page, $conversation, $payload, $runId);
        } finally {
            self::release($page->id, $runId);
        }
    }

    /**
     * A imagem de referência vai junto para o modelo (além da análise em texto), como no Lovable.
     *
     * @return list<mixed>
     */
    private function attachments(?string $path): array
    {
        if (! filled($path)) {
            return [];
        }

        try {
            return [Image::fromStorage($path, UserFileStorage::name())];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $turnContext
     * @param  list<mixed>  $attachments
     * @return array{0: string, 1: array{input: int, output: int}}
     */
    private function prompt(AgentRun $run, ConstrutorConversation $conversation, string $message, array $turnContext, array $attachments = []): array
    {
        $run->step('agent', $run->isPlanMode() ? 'Entendendo o pedido e planejando a tela' : 'Analisando o pedido');

        try {
            $response = (new ConstrutorAgent($run, $this->history($conversation), $turnContext))->prompt($message, $attachments);
        } catch (RequestException $exception) {
            if (! str_contains((string) $exception->response?->body(), 'previous_response_not_found')) {
                throw $exception;
            }

            /**
             * A OpenAI às vezes perde a resposta anterior no meio do laço de ferramentas. O rascunho
             * já guarda o que foi feito, então o turno recomeça uma vez em vez de falhar para o usuário.
             */
            Log::warning('Construtor: resposta anterior perdida pela OpenAI; repetindo o turno.', ['page_id' => $run->page->id]);
            $run->step('agent', 'Retomando de onde parou');
            $response = (new ConstrutorAgent($run, $this->history($conversation), $turnContext))->prompt($message, $attachments);
        }

        return [
            trim((string) $response->text),
            ['input' => (int) $response->usage->promptTokens, 'output' => (int) $response->usage->completionTokens],
        ];
    }

    /**
     * Se o agente terminou com o rascunho reprovado na verificação, devolve os erros a ele e
     * pede a correção (até 2 rodadas) — o usuário não precisa pedir "corrija".
     *
     * @param  array<string, mixed>  $turnContext
     * @return array{0: string, 1: array{input: int, output: int}}
     */
    private function repairUntilValid(AgentRun $run, ConstrutorConversation $conversation, string $message, array $turnContext, string $text): array
    {
        $usage = ['input' => 0, 'output' => 0];

        for ($attempt = 1; $attempt <= 2 && $run->draft->isDirty() && ! $run->draftVerified(); $attempt++) {
            $check = $this->verifier->verify($run);

            /** Compilador indisponível não se resolve editando a tela: não gasta rodadas do modelo. */
            if ($check['valid'] || LambdaRuntime::isCompileInfraFailure($check['errors'])) {
                break;
            }

            $run->step('agent', 'Corrigindo erros da tela (tentativa '.$attempt.')');
            [$text, $more] = $this->prompt($run, $conversation, implode("\n", [
                'Pedido original do usuário: '.$message,
                'Suas alterações ainda não passaram na verificação e por isso não estão no preview. Corrija a causa destes erros, rode CheckPageTool até passar e responda ao usuário com o que foi feito no pedido original:',
                ...array_map(fn (string $error) => '- '.$error, array_slice($check['errors'], 0, 15)),
            ]), $turnContext);
            $usage = $this->sumUsage($usage, $more);
        }

        return [$text, $usage];
    }

    /**
     * @return array<string, mixed>
     */
    private function planPayload(AgentRun $run, string $text): array
    {
        $plan = $run->plan();

        return [
            'assistantMessage' => $text !== '' ? $text : ($plan !== null ? 'Preparei um plano para a tela. Posso montar?' : 'Pode me contar um pouco mais do que a tela precisa ter?'),
            'applied' => false,
            'mode' => 'plan',
            'plan' => $plan,
            'awaitingConfirmation' => $plan !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(AgentRun $run, string $text, string $prompt): array
    {
        $draft = $run->draft;

        if (! $draft->isDirty() && $run->pendingExtOperations() !== []) {
            $schema = $this->applyExtOperations($run);

            return [
                'assistantMessage' => $schema === [] ? ($text !== '' ? $text : 'Criei a estrutura de dados.') : 'Não consegui criar a estrutura de dados: '.implode(' ', $schema),
                'applied' => false,
                'mode' => 'build',
                'errors' => $schema,
                'suggestions' => $run->suggestions(),
            ];
        }

        if (! $draft->isDirty()) {
            return [
                'assistantMessage' => $text !== '' ? $text : 'Não precisei alterar a tela.',
                'applied' => false,
                'mode' => 'build',
                'suggestions' => $run->suggestions(),
            ];
        }

        $check = $run->draftVerified() ? $run->lastCheck() : $this->verifier->verify($run);

        if (! $check['valid']) {
            return [
                'assistantMessage' => LambdaRuntime::isCompileInfraFailure($check['errors'])
                    ? 'O compilador de telas do servidor está indisponível agora, então mantive a tela como estava. Seu pedido está certo: tente de novo em alguns minutos; se continuar, avise o suporte.'
                    : 'Não consegui deixar essa alteração funcionando, então mantive a tela como estava. Pode me dar mais detalhes ou pedir de outra forma?',
                'applied' => false,
                'mode' => 'build',
                'errors' => $check['errors'],
                'suggestions' => $run->suggestions(),
            ];
        }

        $schemaErrors = $this->applyExtOperations($run);

        if ($schemaErrors !== []) {
            return [
                'assistantMessage' => 'Não consegui criar as tabelas de dados que a tela precisa, então mantive a tela como estava.',
                'applied' => false,
                'mode' => 'build',
                'errors' => $schemaErrors,
                'suggestions' => $run->suggestions(),
            ];
        }

        $diff = $draft->diffSummary();
        $version = $this->promote($run, $prompt, $diff);

        return [
            'assistantMessage' => $text !== '' ? $text : 'Pronto, a tela foi atualizada.',
            'applied' => true,
            'mode' => 'build',
            'render_mode' => 'codegen',
            'warnings' => $check['warnings'],
            'diff' => $diff,
            'version_id' => $version,
            'suggestions' => $run->suggestions(),
            'fileEntries' => collect($draft->storedFiles())
                ->map(fn (string $content, string $path) => ['path' => $path, 'hash' => ConstrutorPageFile::hashContent($content)])
                ->values()
                ->all(),
        ];
    }

    /**
     * Cria as tabelas ext declaradas no turno (só depois da tela passar na verificação).
     *
     * @return list<string> erros
     */
    private function applyExtOperations(AgentRun $run): array
    {
        if ($run->pendingExtOperations() === []) {
            return [];
        }

        $run->step('ManageExtTableTool', 'Criando as tabelas de dados da tela');

        try {
            $result = $this->schema->apply($run->pendingExtOperations(), $run->page, $run->user);
        } catch (Throwable $exception) {
            report($exception);

            return [$exception->getMessage()];
        }

        return $result['valid'] ? [] : array_values(array_map('strval', $result['errors']));
    }

    /**
     * @param  list<array{path: string, status: string, added: int, removed: int}>  $diff
     */
    private function promote(AgentRun $run, string $prompt, array $diff): string
    {
        $page = $run->page;
        $files = $run->draft->storedFiles();

        DB::transaction(function () use ($page, $files, $run): void {
            $page->files()->delete();

            foreach ($files as $path => $content) {
                ConstrutorPageFile::query()->create([
                    'page_id' => $page->id,
                    'path' => $path,
                    'content' => $content,
                    'hash' => ConstrutorPageFile::hashContent($content),
                ]);
            }

            $schema = is_array($page->schema) ? $page->schema : [];
            $page->schema = [
                'name' => $schema['name'] ?? $page->name,
                'description' => $schema['description'] ?? '',
                'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []],
            ];
            $page->render_mode = ConstrutorRenderMode::Codegen;
            $page->updated_by = $run->user->id;
            $page->save();
        });

        $page->unsetRelation('files');
        $this->fileSync->syncFiles($page->id, $files);
        PreviewErrorStore::clear($page->id);

        activity()->performedOn($page)->causedBy($run->user)
            ->withProperties(['run_id' => $run->runId, 'diff' => $diff])
            ->log('construtor.agent.applied');

        return $this->versions->save($page, $run->user, mb_substr($prompt, 0, 500), ['diff' => $diff])->id;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function persist(ConstrutorPage $page, ConstrutorConversation $conversation, array $payload, string $runId): array
    {
        $message = ConstrutorMessage::query()->create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => (string) ($payload['assistantMessage'] ?? ''),
            'metadata' => array_filter([
                'applied' => (bool) ($payload['applied'] ?? false),
                'mode' => $payload['mode'] ?? null,
                'awaitingConfirmation' => (bool) ($payload['awaitingConfirmation'] ?? false),
                'plan' => $payload['plan'] ?? null,
                'errors' => $payload['errors'] ?? [],
                'warnings' => $payload['warnings'] ?? [],
                'diff' => $payload['diff'] ?? [],
                'suggestions' => $payload['suggestions'] ?? [],
                'steps' => $payload['steps'] ?? [],
                'version_id' => $payload['version_id'] ?? null,
                'fileEntries' => $payload['fileEntries'] ?? null,
                'render_mode' => $payload['render_mode'] ?? null,
                'run_id' => $payload['run_id'] ?? null,
            ], fn ($value) => $value !== null),
        ]);

        // Libera a tela antes de avisar o estúdio: a próxima ação (ex.: autocorreção) pode vir na hora.
        self::release($page->id, $runId);

        if (tenancy()->initialized && tenant('id')) {
            try {
                ConstrutorMessageSent::dispatch(tenant('id'), $page->id, $message);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $payload + ['message_id' => $message->id];
    }

    /**
     * Último plano proposto ainda não seguido de uma construção.
     *
     * @return array<string, mixed>|null
     */
    private function pendingPlan(ConstrutorConversation $conversation): ?array
    {
        $last = ConstrutorMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('role', 'assistant')
            ->latest('created_at')
            ->first();

        $metadata = is_array($last?->metadata) ? $last->metadata : [];

        return ($metadata['mode'] ?? null) === 'plan' && is_array($metadata['plan'] ?? null) ? $metadata['plan'] : null;
    }

    /**
     * Conversa anterior (sem a mensagem atual, já salva), com planos resumidos para o agente.
     *
     * @return Message[]
     */
    private function history(ConstrutorConversation $conversation): array
    {
        return ConstrutorMessage::query()
            ->where('conversation_id', $conversation->id)
            ->orderBy('created_at')
            ->get()
            ->slice(0, -1)
            ->take(-self::HISTORY_MESSAGES)
            ->map(function (ConstrutorMessage $entry): Message {
                $metadata = is_array($entry->metadata) ? $entry->metadata : [];
                $content = (string) $entry->content;

                if ($entry->role === 'assistant' && is_array($metadata['plan'] ?? null)) {
                    $content .= "\n\n[Plano proposto]\n".json_encode($metadata['plan'], JSON_UNESCAPED_UNICODE);
                }

                if ($entry->role === 'assistant' && ($metadata['diff'] ?? []) !== []) {
                    $content .= "\n\n[Arquivos alterados: ".implode(', ', array_column($metadata['diff'], 'path')).']';
                }

                if ($entry->role === 'assistant' && ($metadata['errors'] ?? []) !== [] && ! ($metadata['applied'] ?? false)) {
                    $content .= "\n\n[Erros pendentes]\n".implode("\n", array_slice($metadata['errors'], 0, 5));
                }

                if ($entry->role === 'user' && is_array($metadata['selectedElement'] ?? null)) {
                    $content .= "\n\n[Elemento selecionado no preview] ".json_encode($metadata['selectedElement'], JSON_UNESCAPED_UNICODE);
                }

                if ($entry->role === 'user' && filled($metadata['referenceImageAnalysis'] ?? null)) {
                    $content .= "\n\n[Referência visual]\n".$metadata['referenceImageAnalysis'];
                }

                return new Message($entry->role === 'assistant' ? 'assistant' : 'user', $content);
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function storedFiles(ConstrutorPage $page): array
    {
        return $page->files()->get(['path', 'content'])->pluck('content', 'path')->all();
    }

    /**
     * @param  array{input: int, output: int}  $first
     * @param  array{input: int, output: int}  $second
     * @return array{input: int, output: int}
     */
    private function sumUsage(array $first, array $second): array
    {
        return ['input' => $first['input'] + $second['input'], 'output' => $first['output'] + $second['output']];
    }

    /**
     * @param  array{input: int, output: int}  $usage
     */
    private function recordUsage(ConstrutorPage $page, User $user, array $usage, string $status, float $startedAt): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $this->usage->record(
            tenantId: (string) tenant('id'),
            userId: (string) $user->id,
            pageId: $page->id,
            provider: (string) config('construtor.agent.provider'),
            model: (string) config('construtor.agent.model'),
            inputTokens: $usage['input'],
            outputTokens: $usage['output'],
            status: $status,
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            metadata: ['agent' => true],
        );
    }

    private function recordSubagentUsage(ConstrutorPage $page, User $user, ?AgentRun $run): void
    {
        $usage = $run?->subagentUsage() ?? ['input' => 0, 'output' => 0];

        if (! tenancy()->initialized || $usage['input'] + $usage['output'] === 0) {
            return;
        }

        $this->usage->record(
            tenantId: (string) tenant('id'),
            userId: (string) $user->id,
            pageId: $page->id,
            provider: (string) config('construtor.agent.provider'),
            model: (string) config('construtor.agent.explore_model'),
            inputTokens: $usage['input'],
            outputTokens: $usage['output'],
            status: 'success',
            durationMs: 0,
            metadata: ['agent' => true, 'subagent' => 'explore_data'],
        );
    }

    private function humanize(Throwable $exception): string
    {
        if ($exception instanceof RateLimitedException) {
            return 'A IA está com muitas solicitações agora. Tente de novo em alguns instantes.';
        }

        if (str_contains(mb_strtolower($exception->getMessage()), 'timed out') || str_contains(mb_strtolower($exception->getMessage()), 'timeout')) {
            return 'A geração demorou mais que o esperado e foi interrompida. Nada foi alterado; tente pedir em partes menores.';
        }

        return 'Não consegui concluir agora. Nada foi alterado na tela; tente novamente.';
    }
}
