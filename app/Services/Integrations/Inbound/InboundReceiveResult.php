<?php

namespace App\Services\Integrations\Inbound;

/**
 * Resposta HTTP do receptor: código e corpo sem detalhes internos.
 */
final readonly class InboundReceiveResult
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(
        public int $status,
        public array $body,
    ) {}

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function make(int $status, string $message, array $extra = []): self
    {
        return new self($status, array_merge(['message' => $message], $extra));
    }
}
