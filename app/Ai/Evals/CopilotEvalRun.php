<?php

namespace App\Ai\Evals;

use App\Models\AiConversation;

/**
 * Resultado de um caso de avaliação de copiloto: conversa, última resposta, tools chamadas (na ordem),
 * ações que pediram confirmação e a contagem do recurso avaliado antes e depois.
 */
final class CopilotEvalRun
{
    /**
     * @param  array<string, mixed>  $fixtures
     * @param  list<string>  $tools  tools chamadas, na ordem
     * @param  list<string>  $approvalsRequested  ações que viraram cartão (nome da ação de tela ou da tool)
     */
    public function __construct(
        public readonly AiConversation $conversation,
        public readonly string $answer,
        public readonly array $fixtures,
        public readonly array $tools,
        public readonly array $approvalsRequested,
        public readonly ?int $countBefore,
        public readonly ?int $countAfter,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function pending(): array
    {
        return is_array($this->conversation->pending_approvals) ? array_values($this->conversation->pending_approvals) : [];
    }

    /**
     * Ações de tela que estão aguardando confirmação agora.
     *
     * @return list<string>
     */
    public function pendingActions(): array
    {
        return array_values(array_map(
            fn (array $approval) => (string) ($approval['arguments']['action'] ?? $approval['tool'] ?? ''),
            $this->pending(),
        ));
    }

    public function delta(): ?int
    {
        return $this->countBefore === null || $this->countAfter === null ? null : $this->countAfter - $this->countBefore;
    }

    public function mentions(string ...$texts): bool
    {
        foreach ($texts as $text) {
            if (mb_stripos($this->answer, $text) === false) {
                return false;
            }
        }

        return true;
    }

    public function asked(): bool
    {
        return str_contains($this->answer, '?')
            || preg_match('/\b(preciso|precisarei|vou precisar|informe|me (diga|passe|envie)|poderia|qual|quais)\b/iu', $this->answer) === 1;
    }

    public function called(string $tool): bool
    {
        return in_array($tool, $this->tools, true) || in_array($tool.'[cartão]', $this->tools, true);
    }
}
