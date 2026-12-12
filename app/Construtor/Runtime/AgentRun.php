<?php

declare(strict_types=1);

namespace App\Construtor\Runtime;

use App\Events\Realtime\ConstrutorStudioProgress;
use App\Models\ConstrutorPage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Estado de um turno do agente do Construtor: página, usuário, rascunho, modo e passos.
 *
 * As tools recebem esta instância (escopo da página/tenant) e registram cada passo, que vira
 * progresso ao vivo no estúdio. O cancelamento é um flag em cache checado a cada passo.
 */
final class AgentRun
{
    public const MODE_PLAN = 'plan';

    public const MODE_BUILD = 'build';

    /** @var list<array{label: string, tool: string, at: string}> */
    private array $steps = [];

    /** @var array<string, mixed>|null */
    private ?array $plan = null;

    /** @var array{valid: bool, errors: list<string>, warnings: list<string>, hash: string}|null */
    private ?array $lastCheck = null;

    /** @var list<string> */
    private array $suggestions = [];

    /** @var list<string> */
    private array $extTablesCreated = [];

    private bool $buildRequested = false;

    /** @var list<array<string, mixed>> operações ext validadas, aplicadas só na promoção do rascunho */
    private array $pendingExtOperations = [];

    /** @var array{input: int, output: int} tokens gastos pelo subagente de dados (modelo próprio) */
    private array $subagentUsage = ['input' => 0, 'output' => 0];

    public function __construct(
        public readonly string $runId,
        public readonly ConstrutorPage $page,
        public readonly User $user,
        public readonly PageDraft $draft,
        public readonly string $mode,
    ) {}

    public function isPlanMode(): bool
    {
        return $this->mode === self::MODE_PLAN;
    }

    public function step(string $tool, string $label): void
    {
        if (self::cancelRequested($this->page->id, $this->runId)) {
            throw new AgentRunCancelled('Geração cancelada pelo usuário.');
        }

        $this->steps[] = ['label' => $label, 'tool' => $tool, 'at' => now()->toIso8601String()];

        if (! tenancy()->initialized || ! tenant('id')) {
            return;
        }

        try {
            ConstrutorStudioProgress::dispatch(tenant('id'), $this->page->id, $label, $this->runId, $tool);
        } catch (Throwable $exception) {
            // Progresso ao vivo é melhor esforço: o turno continua mesmo sem o servidor de realtime.
            report($exception);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     */
    public function queueExtOperations(array $operations): void
    {
        $this->pendingExtOperations = [...$this->pendingExtOperations, ...$operations];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function pendingExtOperations(): array
    {
        return $this->pendingExtOperations;
    }

    public function addSubagentUsage(int $input, int $output): void
    {
        $this->subagentUsage['input'] += $input;
        $this->subagentUsage['output'] += $output;
    }

    /**
     * @return array{input: int, output: int}
     */
    public function subagentUsage(): array
    {
        return $this->subagentUsage;
    }

    /**
     * @return list<array{label: string, tool: string, at: string}>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    public function proposePlan(array $plan): void
    {
        $this->plan = $plan;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function plan(): ?array
    {
        return $this->plan;
    }

    /**
     * @param  array{valid: bool, errors: list<string>, warnings: list<string>}  $result
     */
    public function recordCheck(array $result): void
    {
        $this->lastCheck = $result + ['hash' => $this->draftHash()];
    }

    /**
     * Verdadeiro quando a última verificação aprovou exatamente o conteúdo atual do rascunho.
     */
    public function draftVerified(): bool
    {
        return $this->lastCheck !== null
            && $this->lastCheck['valid']
            && $this->lastCheck['hash'] === $this->draftHash();
    }

    /**
     * @return array{valid: bool, errors: list<string>, warnings: list<string>, hash: string}|null
     */
    public function lastCheck(): ?array
    {
        return $this->lastCheck;
    }

    /**
     * @param  list<string>  $suggestions
     */
    public function suggest(array $suggestions): void
    {
        $this->suggestions = array_values(array_slice(array_filter(array_map('trim', $suggestions)), 0, 3));
    }

    /**
     * @return list<string>
     */
    public function suggestions(): array
    {
        return $this->suggestions;
    }

    public function recordExtTables(array $slugs): void
    {
        $this->extTablesCreated = array_values(array_unique(array_merge($this->extTablesCreated, $slugs)));
    }

    /**
     * @return list<string>
     */
    public function extTablesCreated(): array
    {
        return $this->extTablesCreated;
    }

    public function requestBuild(): void
    {
        $this->buildRequested = true;
    }

    public function buildRequested(): bool
    {
        return $this->buildRequested;
    }

    public function draftHash(): string
    {
        return hash('sha256', json_encode($this->draft->files()) ?: '');
    }

    public static function requestCancel(string $pageId, string $runId): void
    {
        Cache::put(self::cancelKey($pageId, $runId), true, now()->addMinutes(30));
    }

    public static function cancelRequested(string $pageId, string $runId): bool
    {
        return (bool) Cache::get(self::cancelKey($pageId, $runId), false);
    }

    private static function cancelKey(string $pageId, string $runId): string
    {
        return 'construtor:cancel:'.(tenant('id') ?? 'central').':'.$pageId.':'.$runId;
    }
}
