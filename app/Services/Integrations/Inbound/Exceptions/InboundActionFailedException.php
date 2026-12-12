<?php

namespace App\Services\Integrations\Inbound\Exceptions;

use RuntimeException;

/**
 * Uma ação do evento falhou: desfaz a transação do evento inteiro (nenhuma entidade fica pela metade).
 */
class InboundActionFailedException extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $results
     */
    public function __construct(public readonly array $results)
    {
        parent::__construct('Ação do webhook de entrada falhou.');
    }
}
