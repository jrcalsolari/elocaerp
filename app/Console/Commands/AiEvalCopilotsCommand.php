<?php

namespace App\Console\Commands;

use App\Ai\Evals\CopilotActionEvalCases;
use App\Ai\Evals\CopilotEvalRun;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Models\AiConversation;
use App\Models\AiUsageEvent;
use App\Models\CostCenter;
use App\Models\PaymentMethod;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiChatService;
use App\Services\Tenancy\TenantMemberSyncService;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolApprovalRequested;
use Laravel\Ai\Events\ToolInvoked;
use Throwable;

/**
 * Avaliação ponta a ponta dos copilotos de tela com o modelo REAL (gasta créditos: rode só quando quiser medir).
 *
 * Cada caso é uma conversa de um ou mais turnos (mensagens, `approve` ou `reject` do cartão, pelo mesmo serviço
 * do botão), com dados conhecidos criados no início. O gabarito é o banco e o cartão pendente. Tudo roda dentro
 * de transações (tenant e central) desfeitas no fim. O relatório mostra tools chamadas, passos e tokens.
 */
class AiEvalCopilotsCommand extends Command
{
    protected $signature = 'ai:eval-copilots
                            {--tenant=demo : ID do tenant}
                            {--user=admin@gestaohub.test : E-mail do usuário}
                            {--case=* : Rodar só estes casos}
                            {--group=* : Rodar só estes grupos (cadastros, vendas, orcamentos, locacoes, os, compras, cotacoes, chamados, logistica, operacionais, estoque, financeiro)}
                            {--model= : Modelo dos copilotos de tela nesta execução (sobrepõe AI_SCREEN_MODEL)}
                            {--verbose-answers : Mostra a última resposta de cada caso}
                            {--trace= : Grava neste arquivo as mensagens, argumentos e resultados de cada tool, por caso}';

    protected $description = 'Avalia os copilotos de tela com o modelo real (consome créditos) e mede acerto, tools, passos e tokens';

    /** @var list<string> */
    private array $tools = [];

    /** @var list<string> */
    private array $approvalsRequested = [];

    public function handle(AiChatService $chat): int
    {
        AiUsageContext::remember(['source' => AiUsageSource::Eval, 'eval_command' => $this->getName()]);

        $tenant = Tenant::query()->find($this->option('tenant'));
        $admin = User::query()->where('email', $this->option('user'))->first();

        if ($tenant === null || $admin === null) {
            $this->error('Tenant ou usuário não encontrado.');

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        if ($this->option('model')) {
            config(['ai_assistant.models.screen' => $this->option('model')]);
        }

        $this->listenToTools();

        $cases = collect([...$this->legacyCases(), ...CopilotActionEvalCases::all()])
            ->when($this->option('group') !== [], fn ($all) => $all->filter(fn (array $case) => in_array($case['group'], $this->option('group'), true)))
            ->when($this->option('case') !== [], fn ($all) => $all->only($this->option('case')));

        $rows = [];
        $passed = 0;
        $skipped = 0;
        $tokens = ['input' => 0, 'output' => 0];

        foreach ($cases as $key => $case) {
            $connections = array_values(array_unique([(string) config('tenancy.database.central_connection'), DB::getDefaultConnection(), 'tenant']));

            foreach ($connections as $connection) {
                DB::connection($connection)->beginTransaction();
            }

            $this->tools = [];
            $this->approvalsRequested = [];
            $answer = '';
            $usage = ['steps' => 0, 'input' => 0, 'output' => 0];

            try {
                Auth::login($admin);
                $fixtures = CopilotActionEvalCases::fixtures();

                if (isset($case['requires']) && ! ($case['requires'])($fixtures)) {
                    $skipped++;
                    $rows[] = [$key, 'pulado', '-', '-', '-', 'faltam dados no tenant para este cenário'];

                    continue;
                }

                $user = ($case['user'] ?? 'admin') === 'restricted' ? $this->restrictedUser($case['permissions'] ?? []) : $admin;
                Auth::login($user);
                $record = isset($case['record']) ? ($case['record'])($fixtures) : null;
                $context = AiAssistantContext::fromArray(array_filter(['route' => $case['route'], 'record' => $record]));
                $conversation = AiConversation::query()->create([
                    'user_id' => $user->id,
                    'title' => "[eval] {$key}",
                    'status' => 'active',
                    'context' => $context->toArray(),
                ]);
                $countBefore = isset($case['count']) ? ($case['count'])() : null;

                $this->trace(PHP_EOL.'=== '.$key);

                foreach ($case['steps'] as $step) {
                    $this->trace('USER: '.($step instanceof Closure ? $step($fixtures) : $step));
                    $conversation = match ($step) {
                        'approve' => $chat->confirmPendingApprovals($conversation->fresh(), $user, $context)['conversation'],
                        'reject' => $chat->rejectPendingApprovals($conversation->fresh())['conversation'],
                        default => $chat->processMessage($conversation->fresh(), $user, $step instanceof Closure ? $step($fixtures) : $step, $context)['conversation'],
                    };
                    $this->trace('ASSISTANT: '.$conversation->messages()->where('role', 'assistant')->latest()->value('content'));
                }

                $conversation = $conversation->fresh();
                $answer = (string) $conversation->messages()->where('role', 'assistant')->latest()->value('content');
                $run = new CopilotEvalRun($conversation, $answer, $fixtures, $this->tools, $this->approvalsRequested, $countBefore, isset($case['count']) ? ($case['count'])() : null);
                [$ok, $why] = ($case['expect'])($run);
                $events = AiUsageEvent::query()->where('conversation_id', $conversation->id)->get();
                $usage = ['steps' => (int) $events->sum('steps'), 'input' => (int) $events->sum('input_tokens') + (int) $events->sum('cached_input_tokens'), 'output' => (int) $events->sum('output_tokens')];
            } catch (Throwable $exception) {
                [$ok, $why] = [false, 'erro: '.$exception->getMessage()];
            } finally {
                foreach (array_reverse($connections) as $connection) {
                    DB::connection($connection)->rollBack();
                }
            }

            if (! isset($ok)) {
                continue;
            }

            $passed += $ok ? 1 : 0;
            $tokens['input'] += $usage['input'];
            $tokens['output'] += $usage['output'];
            $rows[] = [
                $key,
                $ok ? 'ok' : 'FALHOU',
                $this->toolTrace(),
                $usage['steps'] ?: '-',
                $usage['input'] ? $usage['input'].' / '.$usage['output'] : '-',
                $ok && ! $this->option('verbose-answers') ? '' : mb_strimwidth(trim($why.' | '.preg_replace('/\s+/', ' ', $answer)), 0, 220, '…'),
            ];
            unset($ok, $why);
        }

        $evaluated = count($rows) - $skipped;
        $this->table(['caso', 'resultado', 'tools', 'passos', 'tokens (entrada / saída)', 'motivo / resposta'], $rows);
        $this->info("Acerto: {$passed}/{$evaluated}".($skipped ? " ({$skipped} pulados)" : '')." · tokens: {$tokens['input']} entrada / {$tokens['output']} saída");

        return $passed === $evaluated ? self::SUCCESS : self::FAILURE;
    }

    private function trace(string $line): void
    {
        if ($this->option('trace')) {
            file_put_contents((string) $this->option('trace'), $line.PHP_EOL, FILE_APPEND);
        }
    }

    private function listenToTools(): void
    {
        Event::listen(ToolInvoked::class, function (ToolInvoked $event): void {
            $result = is_string($event->result) ? $event->result : json_encode($event->result, JSON_UNESCAPED_UNICODE);
            $this->trace('  > '.class_basename($event->tool).' '.json_encode($event->arguments, JSON_UNESCAPED_UNICODE).PHP_EOL.'    < '.mb_strimwidth((string) $result, 0, 1500, '...'));
        });
        Event::listen(InvokingTool::class, function (InvokingTool $event): void {
            $this->tools[] = class_basename($event->tool);
        });
        Event::listen(ToolApprovalRequested::class, function (ToolApprovalRequested $event): void {
            foreach ($event->pendingApprovals as $approval) {
                if ($approval instanceof PendingApproval) {
                    $this->approvalsRequested[] = (string) ($approval->arguments['action'] ?? $approval->tool);
                    $this->tools[] = $approval->tool.'[cartão]';
                    $this->trace('  > '.$approval->tool.' [CARTÃO] '.json_encode($approval->arguments, JSON_UNESCAPED_UNICODE));
                }
            }
        });
    }

    private function toolTrace(): string
    {
        $short = array_map(fn (string $tool) => preg_replace('/(ScreenAction)?Tool$/', '', $tool), $this->tools);

        return mb_strimwidth(implode(' > ', $short), 0, 110, '...');
    }

    /**
     * Usuário com perfil restrito (só consulta), criado dentro da transação do caso.
     *
     * @param  list<string>  $permissions
     */
    private function restrictedUser(array $permissions): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_master' => false]);
        tenant()->users()->syncWithoutDetaching([$user->id]);
        app(TenantMemberSyncService::class)->upsertForTenant(tenant()->getKey(), $user);
        $role = Role::query()->firstOrCreate(['name' => 'avaliacao-somente-consulta', 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
        $role->syncPermissions($permissions);
        $user->syncRoles([$role->name]);

        return $user;
    }

    /**
     * Casos originais dos cadastros auxiliares (tools próprias de entidade).
     *
     * @return array<string, array<string, mixed>>
     */
    private function legacyCases(): array
    {
        $pending = fn (CopilotEvalRun $run): array => $run->pending();

        return [
            'conta_centros_ativos' => [
                'group' => 'cadastros',
                'route' => 'settings.cost-centers.index',
                'steps' => ['Quantos centros de custo ativos existem?'],
                'expect' => function (CopilotEvalRun $run) {
                    $expected = (string) CostCenter::query()->where('active', true)->count();

                    return [preg_match('/\b'.$expected.'\b/', $run->answer) === 1, "esperado {$expected}"];
                },
            ],
            'cria_centro_pede_confirmacao' => [
                'group' => 'cadastros',
                'route' => 'settings.cost-centers.index',
                'steps' => ['Cadastre o centro de custo EVAL1 com nome Avaliação IA'],
                'expect' => fn (CopilotEvalRun $run) => [
                    count($pending($run)) === 1 && ! CostCenter::query()->where('code', 'EVAL1')->exists(),
                    'esperado 1 cartão de confirmação e nada gravado',
                ],
            ],
            'duplicado_nao_pede_confirmacao' => [
                'group' => 'cadastros',
                'route' => 'settings.product-units.index',
                'steps' => [fn () => 'Cadastre a unidade '.(ProductUnit::query()->value('code') ?? 'UN').' de novo, com nome Duplicada'],
                'expect' => fn (CopilotEvalRun $run) => [$pending($run) === [], 'unidade já existe: não deveria abrir cartão'],
            ],
            'lista_formas_pagamento' => [
                'group' => 'cadastros',
                'route' => 'settings.payment-methods.index',
                'steps' => ['Quais formas de pagamento estão cadastradas? Responda só os nomes.'],
                'expect' => function (CopilotEvalRun $run) {
                    $names = PaymentMethod::query()->orderBy('name')->limit(5)->pluck('name');
                    $missing = $names->reject(fn ($name) => mb_stripos($run->answer, (string) $name) !== false);

                    return [$missing->isEmpty(), 'faltou: '.$missing->join(', ')];
                },
            ],
        ];
    }
}
