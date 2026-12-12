<?php

declare(strict_types=1);

namespace App\Support\Runtime;

/**
 * Detecta o runtime do Lambda sem depender de pacote, para o código que
 * o Bref não consegue executar lá: disco somente leitura e ausência de Node.
 */
final class LambdaRuntime
{
    public static function isLambda(): bool
    {
        $root = getenv('LAMBDA_TASK_ROOT');

        return is_string($root) && $root !== '';
    }

    /** Prefixo das falhas de infraestrutura da compilação: não são erro no código da tela. */
    public const COMPILE_INFRA_PREFIX = 'Compilador indisponível: ';

    public static function hasCompileFunction(): bool
    {
        $function = config('construtor.compile_function');

        return is_string($function) && $function !== '';
    }

    public static function compilationUnavailableMessage(): string
    {
        return self::COMPILE_INFRA_PREFIX.'no Lambda a compilação roda na função construtorCompile, mas CONSTRUTOR_COMPILE_FUNCTION não está configurada neste ambiente.';
    }

    /**
     * Falha de ambiente (função de compilação ausente, fora do ar ou com resposta inválida), não do código.
     *
     * @param  list<string>  $errors
     */
    public static function isCompileInfraFailure(array $errors): bool
    {
        foreach ($errors as $error) {
            if (is_string($error) && str_starts_with($error, self::COMPILE_INFRA_PREFIX)) {
                return true;
            }
        }

        return false;
    }
}
