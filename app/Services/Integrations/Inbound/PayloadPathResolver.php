<?php

namespace App\Services\Integrations\Inbound;

use InvalidArgumentException;

/**
 * Resolve caminhos no payload JSON: $.a.b, $.items[0].sku, $.items[*].sku, $['chave com espaço'].
 *
 * Um curinga [*] devolve lista; sem curinga, devolve o valor (ou null quando o caminho não existe).
 */
class PayloadPathResolver
{
    /**
     * @param  array<mixed>|null  $payload
     */
    public function get(?array $payload, ?string $path): mixed
    {
        if ($payload === null || $path === null || trim($path) === '') {
            return null;
        }

        $segments = $this->parse($path);
        $results = $this->walk([$payload], $segments, $hasWildcard);

        if ($hasWildcard) {
            return array_values(array_filter($results, fn ($value) => $value !== null));
        }

        return $results[0] ?? null;
    }

    public function isValid(?string $path): bool
    {
        if ($path === null || trim($path) === '') {
            return false;
        }

        try {
            $this->parse($path);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function hasWildcard(string $path): bool
    {
        return in_array('*', $this->parse($path), true);
    }

    /**
     * @return list<string>
     */
    public function parse(string $path): array
    {
        $path = trim($path);

        if ($path === '$') {
            return [];
        }

        if (str_starts_with($path, '$.')) {
            $path = substr($path, 2);
        } elseif (str_starts_with($path, '$[')) {
            $path = substr($path, 1);
        } elseif (str_starts_with($path, '$')) {
            throw new InvalidArgumentException("Caminho inválido: {$path}");
        }

        $segments = [];
        $length = strlen($path);
        $buffer = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $path[$i];

            if ($char === '.') {
                if ($buffer !== '') {
                    $segments[] = $buffer;
                    $buffer = '';
                }

                continue;
            }

            if ($char === '[') {
                if ($buffer !== '') {
                    $segments[] = $buffer;
                    $buffer = '';
                }

                $close = strpos($path, ']', $i);
                if ($close === false) {
                    throw new InvalidArgumentException("Colchete sem fechamento em: {$path}");
                }

                $inner = trim(substr($path, $i + 1, $close - $i - 1));
                if ($inner === '') {
                    throw new InvalidArgumentException("Índice vazio em: {$path}");
                }

                if ((str_starts_with($inner, "'") && str_ends_with($inner, "'"))
                    || (str_starts_with($inner, '"') && str_ends_with($inner, '"'))) {
                    $inner = substr($inner, 1, -1);
                } elseif ($inner !== '*' && ! ctype_digit($inner)) {
                    throw new InvalidArgumentException("Índice inválido em: {$path}");
                }

                $segments[] = $inner;
                $i = $close;

                continue;
            }

            $buffer .= $char;
        }

        if ($buffer !== '') {
            $segments[] = $buffer;
        }

        return $segments;
    }

    /**
     * @param  list<mixed>  $nodes
     * @param  list<string>  $segments
     * @return list<mixed>
     */
    private function walk(array $nodes, array $segments, ?bool &$hasWildcard = false): array
    {
        $hasWildcard = false;

        foreach ($segments as $segment) {
            $next = [];

            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }

                if ($segment === '*') {
                    $hasWildcard = true;
                    foreach (array_is_list($node) ? $node : array_values($node) as $child) {
                        $next[] = $child;
                    }

                    continue;
                }

                $key = ctype_digit($segment) && array_is_list($node) ? (int) $segment : $segment;
                if (array_key_exists($key, $node)) {
                    $next[] = $node[$key];
                }
            }

            $nodes = $next;
        }

        return $nodes;
    }
}
