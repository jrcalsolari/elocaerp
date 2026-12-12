<?php

declare(strict_types=1);

namespace App\Support\Activation;

/**
 * Contexto da importação e da aprovação do Implanter Agent.
 *
 * A pilha fica só na memória do processo. Um job não herda o contexto de quem
 * o enfileirou. O worker restaura o estado anterior ao terminar o job, inclusive
 * quando o job lança exceção.
 */
final class ActivationExecution
{
    private static int $depth = 0;

    /**
     * @var list<int>
     */
    private static array $suspended = [];

    public static function run(callable $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth = max(0, self::$depth - 1);
        }
    }

    public static function isActive(): bool
    {
        return self::$depth > 0;
    }

    public static function suspendForNewExecution(): void
    {
        self::$suspended[] = self::$depth;
        self::$depth = 0;
    }

    public static function resumeSuspendedExecution(): void
    {
        $restored = array_pop(self::$suspended);
        self::$depth = $restored ?? 0;
    }

    public static function forceReset(): void
    {
        self::$depth = 0;
        self::$suspended = [];
    }
}
