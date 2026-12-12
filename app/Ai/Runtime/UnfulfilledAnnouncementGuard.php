<?php

namespace App\Ai\Runtime;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Step;
use Throwable;

/**
 * Rede de segurança para o turno em que o modelo só anuncia a ação ("vou consultar... um momento")
 * e encerra sem chamar ferramenta: o SDK trata esse texto como resposta final e o usuário fica esperando.
 * Detectado o anúncio, o agente recebe uma única continuação para executar o que prometeu.
 */
class UnfulfilledAnnouncementGuard
{
    public const CONTINUATION_PROMPT = '[Instrução interna do sistema] Você anunciou uma ação mas não chamou nenhuma ferramenta. '
        .'Execute agora as consultas que anunciou e responda ao usuário já com o resultado. Não peça confirmação.';

    private const ANNOUNCEMENT_PATTERNS = [
        '/\b(vou|irei|deixa eu|deixe-me|preciso)\s+(agora\s+)?(consultar|verificar|buscar|analisar|levantar|checar|pesquisar|procurar|calcular|conferir|olhar)\b/iu',
        '/\b(um|só um|so um)\s+(momento|instante|minuto)\b/iu',
        '/\baguarde\b/iu',
        '/\bj[áa]\s+(volto|trago|retorno)\b/iu',
    ];

    /**
     * O turno terminou só com a promessa: nenhuma ferramenta chamada, nada aguardando aprovação,
     * nenhuma pergunta ao usuário e um texto que anuncia ação futura.
     */
    public function isUnfulfilled(AgentResponse $response): bool
    {
        if ($response->hasPendingApprovals() || $this->calledAnyTool($response)) {
            return false;
        }

        $text = trim($response->text);

        if ($text === '' || str_ends_with($text, '?')) {
            return false;
        }

        foreach (self::ANNOUNCEMENT_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Devolve a resposta original ou, se ela só anunciou a ação, a resposta da continuação.
     *
     * @param  callable(array<int, Message>): Agent  $makeAgent  recebe as mensagens do turno a acrescentar ao histórico
     * @param  array{conversation_id?: string|null, user_id?: string|null}  $meta
     */
    public function resolve(AgentResponse $response, callable $makeAgent, string $task, string $role, array $meta = []): AgentResponse
    {
        if (! $this->isUnfulfilled($response)) {
            return $response;
        }

        try {
            $agent = $makeAgent([new UserMessage($task), new AssistantMessage($response->text)]);

            return app(AgentKernel::class)->prompt($agent, self::CONTINUATION_PROMPT, $role, $meta);
        } catch (Throwable $exception) {
            report($exception);

            return $response;
        }
    }

    private function calledAnyTool(AgentResponse $response): bool
    {
        if ($response->toolCalls->isNotEmpty()) {
            return true;
        }

        return collect($response->steps)->contains(fn (Step $step) => $step->toolCalls !== []);
    }
}
