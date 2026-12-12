<?php

namespace App\Services\Integrations\Inbound\Exceptions;

use RuntimeException;

/**
 * Dados mapeados recusados pela validação do destino; não adianta tentar de novo sem mudar o mapeamento.
 */
class InboundValidationException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
