<?php

namespace App\Ai\Support\ErpDataQuery;

use RuntimeException;

/**
 * Consulta rejeitada: a mensagem é devolvida à IA para que ela corrija a consulta.
 */
final class ErpDataQueryException extends RuntimeException
{
    public static function permission(string $what, string|array $permission): self
    {
        $names = implode(' ou ', (array) $permission);

        return new self("Sem permissão para consultar {$what} ({$names}).");
    }
}
