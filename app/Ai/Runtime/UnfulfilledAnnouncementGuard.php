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

    public const MISSING_CARD_PROMPT = '[Instrução interna do sistema] Você disse ao usuário que há um cartão de confirmação, mas nenhum cartão foi criado: '
        .'o cartão só existe quando a ferramenta da ação é chamada. Chame agora a ferramenta da ação com o payload completo. '
        .'Se faltar um dado obrigatório que só o usuário sabe, pergunte apenas isso, sem mencionar cartão.';

    public const CHAT_CONFIRMATION_PROMPT = '[Instrução interna do sistema] Não peça confirmação pelo chat: a confirmação é o cartão, que só aparece '
        .'quando a ferramenta da ação é chamada. Se o usuário pediu a ação e os obrigatórios estão resolvidos, chame a ferramenta agora. '
        .'Se faltar um dado obrigatório que só o usuário sabe, pergunte apenas isso.';

    /** Texto que manda o usuário confirmar num cartão. */
    private const CARD_CLAIM_PATTERN = '/\b(confirme|confirmar|confirmação|confirmacao|revise)\b[^.?!]{0,60}\bcart[ãa]o\b|\bcart[ãa]o\b[^.?!]{0,40}\b(abaixo|acima|de confirmação|de confirmacao)\b/iu';

    /** Pergunta de "posso prosseguir?" no fim do turno, em vez do cartão. */
    private const CHAT_CONFIRMATION_PATTERN = '/\\b(deseja|quer|posso|podemos|confirma|gostaria)\\b[^?]{0,80}\\b(prosseguir|continuar|confirmar|cri(ar|e)|registr(ar|e)|execut(ar|e)|grav(ar|e)|lan[cç](ar|e)|envi(ar|e)|fatur(ar|e)|aprov(ar|e)|cancel(ar|e)|exclu(ir|a))\\b[^?]*\\?\\s*$/iu';

    /** Pergunta que pede dado ao usuário (não é pedido de confirmação). */
    private const DATA_QUESTION_PATTERN = '/\b(qual|quais|quantos|quantas|informe|me diga|para quem|de quem)\b/iu';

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
        $continuation = $this->continuationFor($response);

        if ($continuation === null) {
            return $response;
        }

        try {
            $agent = $makeAgent([new UserMessage($task), new AssistantMessage($response->text)]);

            return app(AgentKernel::class)->prompt($agent, $continuation, $role, $meta);
        } catch (Throwable $exception) {
            report($exception);

            return $response;
        }
    }

    /**
     * Continuação para o turno que terminou sem cumprir o que disse: anunciou consulta sem ferramenta, mandou
     * confirmar um cartão que não existe ou pediu confirmação pelo chat. Null quando o turno está completo.
     */
    public function continuationFor(AgentResponse $response): ?string
    {
        if ($this->isUnfulfilled($response)) {
            return self::CONTINUATION_PROMPT;
        }

        if ($response->hasPendingApprovals()) {
            return null;
        }

        $text = trim($response->text);

        if ($text === '') {
            return null;
        }

        if (preg_match(self::CARD_CLAIM_PATTERN, $text) === 1) {
            return self::MISSING_CARD_PROMPT;
        }

        if (preg_match(self::CHAT_CONFIRMATION_PATTERN, $text) === 1 && preg_match(self::DATA_QUESTION_PATTERN, $text) !== 1) {
            return self::CHAT_CONFIRMATION_PROMPT;
        }

        return null;
    }

    private function calledAnyTool(AgentResponse $response): bool
    {
        if ($response->toolCalls->isNotEmpty()) {
            return true;
        }

        return collect($response->steps)->contains(fn (Step $step) => $step->toolCalls !== []);
    }
}
