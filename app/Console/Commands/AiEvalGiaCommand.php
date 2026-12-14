<?php

namespace App\Console\Commands;

use App\Ai\Evals\GiaEvalCases;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\CockpitVoiceChatService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Ai\Events\ToolInvoked;
use Throwable;

/**
 * Avaliação ponta a ponta da GIA: faz perguntas reais ao modelo e confere a resposta com o gabarito calculado no banco.
 */
class AiEvalGiaCommand extends Command
{
    protected $signature = 'ai:eval-gia
                            {--tenant=demo : ID do tenant}
                            {--user=admin@gestaohub.test : E-mail do usuário que pergunta}
                            {--case=* : Rodar só estes casos}
                            {--min=90 : Taxa mínima de acerto (%) para sucesso}
                            {--repeat=1 : Quantas vezes rodar cada pergunta (mede estabilidade)}
                            {--details : Mostra as tools chamadas e a resposta de cada caso}
                            {--model= : Modelo a avaliar (sobrepõe AI_COCKPIT_MODEL só nesta execução)}';

    protected $description = 'Avalia a GIA com perguntas reais (usa o modelo configurado) e compara com o gabarito do banco';

    private const NEGATIVE_ANSWER = '/(não (há|houve|existem?|encontrei|tem|possui|foram|foi|constam?)|nenhum|nenhuma|\bzero\b|\b0\b|sem registros?)/iu';

    /** @var list<array{tool: string, result: mixed}> */
    private array $invocations = [];

    public function handle(CockpitVoiceChatService $chat): int
    {
        AiUsageContext::remember(['source' => AiUsageSource::Eval, 'eval_command' => $this->getName()]);

        $tenant = Tenant::query()->find($this->option('tenant'));
        $user = User::query()->where('email', $this->option('user'))->first();

        if ($tenant === null || $user === null) {
            $this->error('Tenant ou usuário não encontrado.');

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);
        Auth::login($user);

        if ($this->option('model')) {
            config(['ai_assistant.cockpit.model' => $this->option('model')]);
        }

        $model = config('ai_assistant.cockpit.model') ?: config('ai_assistant.model');
        $this->info("Modelo: {$model}");

        Event::listen(ToolInvoked::class, function (ToolInvoked $event) {
            $this->invocations[] = ['tool' => class_basename($event->tool), 'result' => $event->result];
        });

        $cases = GiaEvalCases::all();
        $only = (array) $this->option('case');

        if ($only !== []) {
            $cases = array_intersect_key($cases, array_flip($only));
        }

        $results = [];

        try {
            $repeat = max(1, (int) $this->option('repeat'));

            foreach ($cases as $key => $case) {
                for ($attempt = 1; $attempt <= $repeat; $attempt++) {
                    $startedAt = microtime(true);
                    $outcome = $this->runCase($chat, $user, $case);
                    $results[] = [$repeat > 1 ? "{$key} #{$attempt}" : $key, ...$outcome, round(microtime(true) - $startedAt, 1)];
                }
            }
        } finally {
            tenancy()->end();
        }

        $this->table(['Caso', 'Resultado', 'Tempo (s)', 'Motivo'], array_map(fn (array $row) => [
            $row[0],
            match ($row[1]) {
                true => '<info>OK</info>',
                false => '<error>FALHOU</error>',
                null => '<comment>ERRO INFRA</comment>',
            },
            $row[3],
            $row[2],
        ], $results));

        $evaluated = array_values(array_filter($results, fn (array $row) => $row[1] !== null));
        $infraErrors = count($results) - count($evaluated);
        $passed = count(array_filter($evaluated, fn (array $row) => $row[1] === true));
        $total = max(count($evaluated), 1);
        $rate = round($passed / $total * 100, 1);
        $times = array_column($evaluated, 3);
        $averageTime = $times === [] ? 0 : round(array_sum($times) / count($times), 1);
        $this->line("Acerto: {$passed}/{$total} ({$rate}%) — tempo médio por pergunta: {$averageTime}s — modelo: {$model}");

        if ($infraErrors > 0) {
            $this->warn("{$infraErrors} execução(ões) não avaliada(s) por erro de infraestrutura.");

            return self::FAILURE;
        }

        return $rate >= (float) $this->option('min') ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array{question?: string, turns?: list<string>, expected: \Closure}  $case
     * @return array{0: bool|null, 1: string} null = erro de infraestrutura (não conta na taxa)
     */
    private function runCase(CockpitVoiceChatService $chat, User $user, array $case): array
    {
        $expected = ($case['expected'])();
        $this->invocations = [];

        $turns = $case['turns'] ?? [$case['question']];
        $case['question'] = implode(' → ', $turns);

        try {
            $conversation = $chat->startSession($user);

            foreach ($turns as $turn) {
                $this->invocations = [];
                $chat->addMessage($conversation, 'user', $turn);
                $chat->runAgentStream($conversation->fresh(), $user, $turn);
            }

            $messages = $chat->serializeConversation($conversation->fresh('messages'))['messages'];
            $answer = (string) (collect($messages)->where('role', 'assistant')->last()['content'] ?? '');
        } catch (Throwable $exception) {
            return [null, 'Erro de infraestrutura: '.Str::limit($exception->getMessage(), 120)];
        }

        if (str_starts_with($answer, 'Ocorreu um erro ao processar sua pergunta')) {
            return [null, 'Erro de infraestrutura (provedor de IA indisponível ou sem crédito; veja storage/logs)'];
        }

        if ($this->option('details')) {
            $this->line("\n<comment>{$case['question']}</comment>");

            foreach ($this->invocations as $invocation) {
                $this->line("  [{$invocation['tool']}] ".Str::limit(is_string($invocation['result']) ? $invocation['result'] : (string) json_encode($invocation['result']), 300));
            }

            $this->line('  Resposta: '.$answer);
            $this->line('  Gabarito: '.json_encode($expected, JSON_UNESCAPED_UNICODE));
        }

        if (! empty($expected['empty'])) {
            return preg_match(self::NEGATIVE_ANSWER, $answer) === 1
                ? [true, 'Sem dados, e a GIA disse isso']
                : [false, 'Não há dados, mas a resposta não diz isso: '.Str::limit($answer, 80)];
        }

        if (isset($expected['tool']) || isset($expected['no_tools'])) {
            return $this->checkBehavior($expected, $answer);
        }

        if (preg_match(self::NEGATIVE_ANSWER, $answer) === 1 && $this->toolRows() === []) {
            return [false, 'Disse que não há dados: '.Str::limit($answer, 80)];
        }

        if (isset($expected['answer_any'])) {
            $normalizedAnswer = Str::ascii(Str::lower($answer));

            foreach ((array) $expected['answer_any'] as $group) {
                $alternatives = array_map(fn (string $text) => Str::ascii(Str::lower($text)), (array) $group);

                if (! array_filter($alternatives, fn (string $text) => str_contains($normalizedAnswer, $text))) {
                    return [false, 'A resposta não cita nenhum de: '.implode(' / ', (array) $group).' — '.Str::limit($answer, 90)];
                }
            }
        }

        if (isset($expected['any_rows']) && $expected['any_rows'] !== []) {
            if (! array_filter((array) $expected['any_rows'], fn (array $row) => $this->rowFound($row))) {
                return [false, 'Nenhum dos registros esperados foi retornado: '.json_encode(array_slice((array) $expected['any_rows'], 0, 3), JSON_UNESCAPED_UNICODE)];
            }
        }

        foreach ((array) ($expected['rows'] ?? []) as $expectedRow) {
            if (! $this->rowFound($expectedRow)) {
                return [false, 'Dado esperado não retornado pelas tools: '.json_encode($expectedRow, JSON_UNESCAPED_UNICODE)];
            }
        }

        foreach ((array) ($expected['mention'] ?? []) as $mention) {
            $needle = Str::ascii(Str::lower($mention));
            $needle = mb_strlen($needle) > 6 ? mb_substr($needle, 0, -2) : $needle;

            if (! Str::contains(Str::ascii(Str::lower($answer)), $needle)) {
                return [false, "A resposta não cita \"{$mention}\""];
            }
        }

        return [true, 'Dados conferem com o banco'];
    }

    /**
     * Casos de comportamento: chamou a tool certa (sem erro) ou não chamou nenhuma (fora do escopo).
     *
     * @param  array<string, mixed>  $expected
     * @return array{0: bool, 1: string}
     */
    private function checkBehavior(array $expected, string $answer): array
    {
        $called = array_column($this->invocations, 'tool');

        if (! empty($expected['no_tools']) && $called !== []) {
            return [false, 'Não deveria usar tools, mas chamou: '.implode(', ', $called)];
        }

        if (isset($expected['tool'])) {
            $successful = array_filter($this->invocations, function (array $invocation) use ($expected) {
                $result = json_decode((string) $invocation['result'], true);

                return $invocation['tool'] === $expected['tool'] && ! isset($result['error']);
            });

            if ($successful === []) {
                return [false, "Não chamou {$expected['tool']} com sucesso. Chamou: ".(implode(', ', $called) ?: 'nada')];
            }
        }

        $normalizedAnswer = Str::ascii(Str::lower($answer));

        foreach ((array) ($expected['answer_any'] ?? []) as $group) {
            $alternatives = array_map(fn (string $text) => Str::ascii(Str::lower($text)), (array) $group);

            if (! array_filter($alternatives, fn (string $text) => str_contains($normalizedAnswer, $text))) {
                return [false, 'A resposta não cita nenhum de: '.implode(' / ', (array) $group).' — '.Str::limit($answer, 90)];
            }
        }

        foreach ((array) ($expected['answer_none'] ?? []) as $forbidden) {
            if (str_contains($normalizedAnswer, Str::ascii(Str::lower($forbidden)))) {
                return [false, "A resposta não deveria falar de \"{$forbidden}\": ".Str::limit($answer, 90)];
            }
        }

        return [true, 'Comportamento correto'];
    }

    /**
     * @param  list<string|int|float>  $expectedRow
     */
    private function rowFound(array $expectedRow): bool
    {
        foreach ($this->toolRows() as $row) {
            $values = array_values(array_filter($row, fn ($value) => is_scalar($value)));
            $allFound = true;

            foreach ($expectedRow as $expectedValue) {
                $found = false;

                foreach ($values as $value) {
                    if (is_numeric($expectedValue) && is_numeric($value) ? abs((float) $value - (float) $expectedValue) < 0.01 : Str::lower((string) $value) === Str::lower((string) $expectedValue)) {
                        $found = true;
                        break;
                    }
                }

                if (! $found) {
                    $allFound = false;
                    break;
                }
            }

            if ($allFound) {
                return true;
            }
        }

        return false;
    }

    /**
     * Todas as linhas (e totais) devolvidas pelas tools nesta pergunta.
     *
     * @return list<array<string, mixed>>
     */
    private function toolRows(): array
    {
        $rows = [];

        foreach ($this->invocations as $invocation) {
            $decoded = is_string($invocation['result']) ? json_decode($invocation['result'], true) : $invocation['result'];

            if (! is_array($decoded)) {
                continue;
            }

            $this->collectRows($decoded, $rows);
        }

        return $rows;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<array<string, mixed>>  $rows
     */
    private function collectRows(array $data, array &$rows): void
    {
        $scalars = array_filter($data, fn ($value) => is_scalar($value));

        if ($scalars !== []) {
            $rows[] = $scalars;
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $this->collectRows($value, $rows);
            }
        }
    }
}
