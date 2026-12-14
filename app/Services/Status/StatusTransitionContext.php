<?php

namespace App\Services\Status;

/**
 * Dados da transição em andamento (comentário, transição configurada, autor), lidos pelo
 * sincronizador ao gravar o histórico. Preenchido pelo StatusWorkflowService durante a transição;
 * mudanças feitas pelo sistema (sem contexto) ficam registradas sem transição.
 */
class StatusTransitionContext
{
    private ?string $comment = null;

    private ?string $transitionId = null;

    private ?string $userId = null;

    private ?string $preferredDefinitionId = null;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function within(?string $comment, ?string $transitionId, ?string $userId, callable $callback, ?string $preferredDefinitionId = null): mixed
    {
        $previous = [$this->comment, $this->transitionId, $this->userId, $this->preferredDefinitionId];
        [$this->comment, $this->transitionId, $this->userId, $this->preferredDefinitionId] = [$comment, $transitionId, $userId, $preferredDefinitionId];

        try {
            return $callback();
        } finally {
            [$this->comment, $this->transitionId, $this->userId, $this->preferredDefinitionId] = $previous;
        }
    }

    /**
     * Situação de destino escolhida na transição em andamento: quando o handler grava o estado base,
     * o sincronizador aplica esta situação em vez da padrão da base.
     */
    public function preferredDefinitionId(): ?string
    {
        return $this->preferredDefinitionId;
    }

    public function comment(): ?string
    {
        return $this->comment;
    }

    public function transitionId(): ?string
    {
        return $this->transitionId;
    }

    public function userId(): ?string
    {
        return $this->userId ?? (auth()->check() ? (string) auth()->id() : null);
    }
}
