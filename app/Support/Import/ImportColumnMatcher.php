<?php

declare(strict_types=1);

namespace App\Support\Import;

/**
 * Sugere o de/para: cada coluna do arquivo para o campo cujo nome, rótulo ou sinônimo combina.
 * Primeiro as correspondências exatas, depois as parciais; um campo recebe no máximo uma coluna.
 */
final class ImportColumnMatcher
{
    /**
     * @param  list<string>  $headers
     * @param  list<array<string, mixed>>  $fields
     * @return array{map: array<string, string>, confidence: array<string, string>}
     */
    public static function suggest(array $headers, array $fields): array
    {
        $map = [];
        $confidence = [];
        $used = [];
        $tokens = [];

        foreach ($headers as $header) {
            $tokens[$header] = ImportValueNormalizer::token($header);
        }

        foreach ($headers as $header) {
            foreach ($fields as $field) {
                if (isset($used[$field['key']]) || $tokens[$header] === '') {
                    continue;
                }

                if (in_array($tokens[$header], $field['aliases'], true)) {
                    $map[$header] = $field['key'];
                    $confidence[$header] = 'exact';
                    $used[$field['key']] = true;

                    break;
                }
            }
        }

        foreach ($headers as $header) {
            if (isset($map[$header]) || strlen($tokens[$header]) < 4) {
                continue;
            }

            foreach ($fields as $field) {
                if (isset($used[$field['key']]) || $field['source'] === 'match') {
                    continue;
                }

                foreach ($field['aliases'] as $alias) {
                    if (strlen($alias) >= 4 && (str_contains($tokens[$header], $alias) || str_contains($alias, $tokens[$header]))) {
                        $map[$header] = $field['key'];
                        $confidence[$header] = 'partial';
                        $used[$field['key']] = true;

                        continue 3;
                    }
                }
            }
        }

        return ['map' => $map, 'confidence' => $confidence];
    }

    /**
     * Assinatura do layout do arquivo (mesmas colunas, mesma ordem), para lembrar o de/para.
     *
     * @param  list<string>  $headers
     */
    public static function signature(array $headers): string
    {
        return hash('sha256', implode('|', array_map(fn (string $header) => ImportValueNormalizer::token($header), $headers)));
    }
}
