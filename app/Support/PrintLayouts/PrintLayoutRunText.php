<?php

namespace App\Support\PrintLayouts;

/**
 * Junta runs de texto/placeholder com espaçamento seguro entre tokens.
 */
final class PrintLayoutRunText
{
    /**
     * @param  list<string>  $parts
     */
    public static function join(array $parts): string
    {
        $out = '';

        foreach ($parts as $part) {
            $part = (string) $part;
            if ($part === '') {
                continue;
            }

            if ($out === '') {
                $out = $part;

                continue;
            }

            $needsSpace = ! preg_match('/\s$/u', $out)
                && ! preg_match('/^\s/u', $part)
                && ! preg_match('/^[.,;:!?%)\]}°]/u', $part)
                && ! preg_match('/[({\[]$/u', $out);

            $out .= ($needsSpace ? ' ' : '').$part;
        }

        return $out;
    }

    /**
     * Insere espaço literal no início do próximo run quando o anterior
     * terminaria colado (ex.: "Total" + "{{totais.total}}").
     *
     * @param  list<array<string, mixed>>  $runs
     * @return list<array<string, mixed>>
     */
    public static function withSoftSpaces(array $runs): array
    {
        $out = [];
        $prev = null;

        foreach ($runs as $run) {
            if (! is_array($run)) {
                continue;
            }

            $text = self::runRawText($run);
            if ($prev !== null && $text !== '' && self::needsSoftSpace($prev, $text)) {
                if (($run['type'] ?? null) === 'placeholder') {
                    $out[] = [
                        'text' => ' ',
                        'bold' => false,
                        'italic' => false,
                        'underline' => false,
                        'strike' => false,
                        'color' => $run['color'] ?? '#111827',
                        'background' => null,
                        'fontFamily' => $run['fontFamily'] ?? 'Arial',
                        'fontSizePt' => $run['fontSizePt'] ?? 11,
                        'link' => null,
                    ];
                } else {
                    $run['text'] = ' '.$text;
                }
            }

            $out[] = $run;
            if ($text !== '') {
                $prev = $text;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private static function runRawText(array $run): string
    {
        if (($run['type'] ?? null) === 'placeholder') {
            $path = (string) ($run['path'] ?? '');

            return $path !== '' ? '{{'.$path.'}}' : '';
        }

        return (string) ($run['text'] ?? '');
    }

    private static function needsSoftSpace(string $prev, string $next): bool
    {
        return ! preg_match('/\s$/u', $prev)
            && ! preg_match('/^\s/u', $next)
            && ! preg_match('/^[.,;:!?%)\]}°]/u', $next)
            && ! preg_match('/[({\[]$/u', $prev);
    }
}
