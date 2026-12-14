<?php

namespace App\Ai\Usage;

use App\Enums\AiUsageSource;
use Illuminate\Support\Facades\Context;

/**
 * Origem do uso de IA (funcionalidade, tela, rota, conversa, usuário) acumulada ao longo do request ou job.
 * Vive no Context oculto do Laravel, então acompanha jobs enfileirados sem aparecer nos logs.
 */
final class AiUsageContext
{
    public const KEY = 'ai_usage_origin';

    /** Chaves com coluna própria em ai_usage_events; o resto vai para a coluna context (json). */
    public const COLUMN_KEYS = ['source', 'screen_key', 'route_name', 'role', 'conversation_id', 'user_id', 'requested_model', 'agent_label'];

    /**
     * Executa o callback com a origem informada somada à atual; a origem anterior volta ao final.
     *
     * @template TReturn
     *
     * @param  array<string, mixed>  $origin
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function scope(array $origin, callable $callback): mixed
    {
        return Context::scope($callback, hidden: [self::KEY => self::merge(self::current(), $origin)]);
    }

    /**
     * Soma dados à origem até o fim do request/job (usado pelo middleware).
     *
     * @param  array<string, mixed>  $origin
     */
    public static function remember(array $origin): void
    {
        Context::addHidden(self::KEY, self::merge(self::current(), $origin));
    }

    /**
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $origin = Context::getHidden(self::KEY, []);

        return is_array($origin) ? $origin : [];
    }

    public static function source(): ?AiUsageSource
    {
        $source = self::current()['source'] ?? null;

        return $source instanceof AiUsageSource ? $source : AiUsageSource::tryFrom((string) $source);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $extra): array
    {
        foreach ($extra as $key => $value) {
            if ($value instanceof AiUsageSource) {
                $value = $value->value;
            }

            /** Rodadas de avaliação interna continuam marcadas como avaliação, mesmo passando pelas telas reais. */
            if ($key === 'source' && ($base['source'] ?? null) === AiUsageSource::Eval->value) {
                continue;
            }

            if ($value !== null && $value !== '') {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
