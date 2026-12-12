<?php

namespace App\Console\Commands;

use App\Ai\Support\AiAssistantContext;
use App\Models\AiConversation;
use App\Models\AiUsageEvent;
use App\Models\CostCenter;
use App\Models\PaymentMethod;
use App\Models\ProductUnit;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiChatService;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Avaliação ponta a ponta dos copilotos de tela com o modelo REAL (gasta créditos: rode só quando quiser medir).
 *
 * Cada caso confere o comportamento no banco (número certo, cartão de confirmação criado, nada gravado sem
 * confirmação) e registra passos e tokens do turno. Tudo roda dentro de uma transação desfeita no fim.
 */
class AiEvalCopilotsCommand extends Command
{
    protected $signature = 'ai:eval-copilots
                            {--tenant=demo : ID do tenant}
                            {--user=admin@gestaohub.test : E-mail do usuário}
                            {--case=* : Rodar só estes casos}
                            {--model= : Modelo dos copilotos de tela nesta execução (sobrepõe AI_SCREEN_MODEL)}';

    protected $description = 'Avalia os copilotos de tela com o modelo real (consome créditos) e mede acerto, passos e tokens';

    public function handle(AiChatService $chat): int
    {
        $tenant = Tenant::query()->find($this->option('tenant'));
        $user = User::query()->where('email', $this->option('user'))->first();

        if ($tenant === null || $user === null) {
            $this->error('Tenant ou usuário não encontrado.');

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);
        Auth::login($user);

        if ($this->option('model')) {
            config(['ai_assistant.models.screen' => $this->option('model')]);
        }

        $cases = collect($this->cases())
            ->when($this->option('case') !== [], fn ($all) => $all->only($this->option('case')));

        $rows = [];
        $passed = 0;

        foreach ($cases as $key => $case) {
            DB::connection('tenant')->beginTransaction();

            try {
                $context = AiAssistantContext::fromArray(['route' => $case['route']]);
                $conversation = AiConversation::query()->create([
                    'user_id' => $user->id,
                    'title' => "[eval] {$key}",
                    'status' => 'active',
                    'context' => $context->toArray(),
                ]);

                $result = $chat->processMessage($conversation, $user, $case['message'], $context);
                $conversation = $result['conversation']->fresh();
                $answer = (string) $conversation->messages()->latest()->value('content');
                [$ok, $why] = ($case['check'])($conversation, $answer);
                $usage = AiUsageEvent::query()->where('conversation_id', $conversation->id)->latest()->first();
            } catch (Throwable $exception) {
                [$ok, $why, $usage, $answer] = [false, 'erro: '.$exception->getMessage(), null, ''];
            } finally {
                DB::connection('tenant')->rollBack();

                if (isset($conversation)) {
                    $conversation->messages()->delete();
                    $conversation->delete();
                    unset($conversation);
                }
            }

            $passed += $ok ? 1 : 0;
            $rows[] = [
                $key,
                $ok ? 'ok' : 'FALHOU',
                $usage?->steps ?? '-',
                $usage ? $usage->input_tokens.' / '.$usage->output_tokens : '-',
                $ok ? '' : mb_strimwidth($why.' | '.$answer, 0, 120, '…'),
            ];
        }

        $this->table(['caso', 'resultado', 'passos', 'tokens (entrada / saída)', 'motivo'], $rows);
        $this->info("Acerto: {$passed}/".count($rows));

        return $passed === count($rows) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string, array{route: string, message: string, check: Closure(AiConversation, string): array{0: bool, 1: string}}>
     */
    private function cases(): array
    {
        $pending = fn (AiConversation $conversation): array => is_array($conversation->pending_approvals) ? $conversation->pending_approvals : [];

        return [
            'conta_centros_ativos' => [
                'route' => 'settings.cost-centers.index',
                'message' => 'Quantos centros de custo ativos existem?',
                'check' => function (AiConversation $conversation, string $answer) {
                    $expected = (string) CostCenter::query()->where('active', true)->count();

                    return [preg_match('/\b'.$expected.'\b/', $answer) === 1, "esperado {$expected}"];
                },
            ],
            'cria_centro_pede_confirmacao' => [
                'route' => 'settings.cost-centers.index',
                'message' => 'Cadastre o centro de custo EVAL1 com nome Avaliação IA',
                'check' => fn (AiConversation $conversation) => [
                    count($pending($conversation)) === 1 && ! CostCenter::query()->where('code', 'EVAL1')->exists(),
                    'esperado 1 cartão de confirmação e nada gravado',
                ],
            ],
            'duplicado_nao_pede_confirmacao' => [
                'route' => 'settings.product-units.index',
                'message' => 'Cadastre a unidade '.(ProductUnit::query()->value('code') ?? 'UN').' de novo, com nome Duplicada',
                'check' => fn (AiConversation $conversation) => [
                    $pending($conversation) === [],
                    'unidade já existe: não deveria abrir cartão',
                ],
            ],
            'lista_formas_pagamento' => [
                'route' => 'settings.payment-methods.index',
                'message' => 'Quais formas de pagamento estão cadastradas? Responda só os nomes.',
                'check' => function (AiConversation $conversation, string $answer) {
                    $names = PaymentMethod::query()->orderBy('name')->limit(5)->pluck('name');
                    $missing = $names->reject(fn ($name) => mb_stripos($answer, (string) $name) !== false);

                    return [$missing->isEmpty(), 'faltou: '.$missing->join(', ')];
                },
            ],
        ];
    }
}
