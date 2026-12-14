<?php

namespace App\Ai\Support\ScreenActions;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Datas que o assistente manda nos campos de data das ações: expressões relativas ("tomorrow", "+30 days",
 * "next friday 09:00") e dd/mm/aaaa viram data absoluta no fuso da aplicação, para o modelo não precisar
 * calcular calendário. Data já absoluta (aaaa-mm-dd) fica como veio; texto que não é data também, e a
 * validação da tela responde.
 */
final class RelativeDate
{
    public static function resolve(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '' || preg_match('/^\d{4}-\d{2}-\d{2}/', trim($value)) === 1) {
            return $value;
        }

        $text = trim($value);
        $hasTime = preg_match('/\d{1,2}:\d{2}|\d{1,2}\s*(h|am|pm)\b/i', $text) === 1;

        try {
            $date = preg_match('#^(\d{2})/(\d{2})/(\d{4})(.*)$#', $text, $parts) === 1
                ? Carbon::parse("{$parts[3]}-{$parts[2]}-{$parts[1]}{$parts[4]}", config('app.timezone'))
                : Carbon::parse($text, config('app.timezone'));
        } catch (Throwable) {
            return $value;
        }

        return $date->format($hasTime ? 'Y-m-d H:i' : 'Y-m-d');
    }

    /**
     * Data para exibir no cartão de confirmação (dd/mm/aaaa, com hora quando houver).
     */
    public static function display(mixed $value): mixed
    {
        $resolved = self::resolve($value);

        if (! is_string($resolved) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/', $resolved, $parts) !== 1) {
            return $value;
        }

        return "{$parts[3]}/{$parts[2]}/{$parts[1]}".(isset($parts[4]) && ($parts[4] !== '00' || $parts[5] !== '00') ? " {$parts[4]}:{$parts[5]}" : '');
    }
}
