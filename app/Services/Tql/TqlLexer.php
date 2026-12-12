<?php

namespace App\Services\Tql;

/**
 * Tokeniza uma consulta TQL. Cada token: ['type' => ..., 'value' => ..., 'pos' => int].
 *
 * Tipos: lparen, rparen, comma, op, string, number, ident, keyword, eof.
 * Palavras reservadas (case-insensitive): AND OR NOT IN IS EMPTY BETWEEN ORDER BY ASC DESC.
 */
class TqlLexer
{
    private const KEYWORDS = ['AND', 'OR', 'NOT', 'IN', 'IS', 'EMPTY', 'BETWEEN', 'MONTH', 'ORDER', 'BY', 'ASC', 'DESC'];

    /**
     * @return array<int, array{type:string, value:mixed, pos:int}>
     */
    public function tokenize(string $input): array
    {
        $tokens = [];
        $len = strlen($input);
        $i = 0;

        while ($i < $len) {
            $char = $input[$i];

            // Espaços
            if (ctype_space($char)) {
                $i++;

                continue;
            }

            // Pontuação
            if ($char === '(') {
                $tokens[] = ['type' => 'lparen', 'value' => '(', 'pos' => $i];
                $i++;

                continue;
            }
            if ($char === ')') {
                $tokens[] = ['type' => 'rparen', 'value' => ')', 'pos' => $i];
                $i++;

                continue;
            }
            if ($char === ',') {
                $tokens[] = ['type' => 'comma', 'value' => ',', 'pos' => $i];
                $i++;

                continue;
            }

            $notLike = substr($input, $i, 2);
            if ($notLike === '!~') {
                $tokens[] = ['type' => 'op', 'value' => '!~', 'pos' => $i];
                $i += 2;

                continue;
            }
            $two = substr($input, $i, 2);
            if (in_array($two, ['!=', '>=', '<='], true)) {
                $tokens[] = ['type' => 'op', 'value' => $two, 'pos' => $i];
                $i += 2;

                continue;
            }
            if (in_array($char, ['=', '>', '<', '~', '^', '$'], true)) {
                $tokens[] = ['type' => 'op', 'value' => $char, 'pos' => $i];
                $i++;

                continue;
            }

            // Strings entre aspas
            if ($char === '"' || $char === "'") {
                $quote = $char;
                $j = $i + 1;
                $buf = '';
                while ($j < $len && $input[$j] !== $quote) {
                    // escape simples com barra invertida
                    if ($input[$j] === '\\' && $j + 1 < $len) {
                        $buf .= $input[$j + 1];
                        $j += 2;

                        continue;
                    }
                    $buf .= $input[$j];
                    $j++;
                }
                if ($j >= $len) {
                    throw new TqlException("String não terminada na posição {$i}.");
                }
                $tokens[] = ['type' => 'string', 'value' => $buf, 'pos' => $i];
                $i = $j + 1;

                continue;
            }

            // Números
            if (ctype_digit($char)) {
                $j = $i;
                $buf = '';
                while ($j < $len && (ctype_digit($input[$j]) || $input[$j] === '.')) {
                    $buf .= $input[$j];
                    $j++;
                }
                $tokens[] = ['type' => 'number', 'value' => $buf, 'pos' => $i];
                $i = $j;

                continue;
            }

            // Identificadores / palavras reservadas / valores nus
            if (ctype_alpha($char) || $char === '_') {
                $j = $i;
                $buf = '';
                while ($j < $len && (ctype_alnum($input[$j]) || in_array($input[$j], ['_', '.', '@'], true))) {
                    $buf .= $input[$j];
                    $j++;
                }
                $upper = strtoupper($buf);
                if (in_array($upper, self::KEYWORDS, true)) {
                    $tokens[] = ['type' => 'keyword', 'value' => $upper, 'pos' => $i];
                } else {
                    $tokens[] = ['type' => 'ident', 'value' => $buf, 'pos' => $i];
                }
                $i = $j;

                continue;
            }

            throw new TqlException("Caractere inesperado '{$char}' na posição {$i}.");
        }

        $tokens[] = ['type' => 'eof', 'value' => null, 'pos' => $len];

        return $tokens;
    }
}
