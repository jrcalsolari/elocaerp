<?php

namespace App\Services\Integrations\Inbound;

use App\Models\User;

/**
 * Contexto de uma execução do mapeamento: payload completo, elemento atual (nos grupos filhos), quem grava
 * e o resultado das ações anteriores do mesmo evento ($actions.<chave>.id).
 */
final readonly class InboundMappingContext
{
    /**
     * @param  array<mixed>  $payload
     * @param  array<mixed>|null  $element
     * @param  array<string, array<string, mixed>>  $actions  resultado das ações já executadas, por chave
     */
    public function __construct(
        public array $payload,
        public string $sourceSystem,
        public ?User $actingUser = null,
        public ?array $element = null,
        public array $actions = [],
    ) {}

    /**
     * @param  array<mixed>  $element
     */
    public function forElement(array $element): self
    {
        return new self($this->payload, $this->sourceSystem, $this->actingUser, $element, $this->actions);
    }

    /**
     * Base para caminhos relativos: o elemento do grupo filho ou o payload inteiro.
     *
     * @return array<mixed>
     */
    public function scope(): array
    {
        return $this->element ?? $this->payload;
    }
}
