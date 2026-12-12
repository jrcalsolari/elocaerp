<?php

namespace App\Support\Tql;

use App\Services\Tql\TqlException;

final class TqlMonthValue
{
    /** @var array<string, int> */
    private const PT_NAMES = [
        'janeiro' => 1,
        'jan' => 1,
        'fevereiro' => 2,
        'fev' => 2,
        'marco' => 3,
        'março' => 3,
        'mar' => 3,
        'abril' => 4,
        'abr' => 4,
        'maio' => 5,
        'mai' => 5,
        'junho' => 6,
        'jun' => 6,
        'julho' => 7,
        'jul' => 7,
        'agosto' => 8,
        'ago' => 8,
        'setembro' => 9,
        'set' => 9,
        'outubro' => 10,
        'out' => 10,
        'novembro' => 11,
        'nov' => 11,
        'dezembro' => 12,
        'dez' => 12,
    ];

    /**
     * @param  array{kind: string, value?: mixed, items?: array}|null  $valueNode
     */
    public static function fromTqlValue(?array $valueNode): int
    {
        if ($valueNode === null) {
            throw new TqlException('Informe o mês (1–12 ou nome do mês).');
        }

        if ($valueNode['kind'] === 'list') {
            $items = $valueNode['items'] ?? [];
            if (count($items) !== 1) {
                throw new TqlException('IN MONTH exige exatamente um valor de mês.');
            }

            return self::parseScalar($items[0]);
        }

        return self::parseScalar($valueNode);
    }

    /**
     * @param  array{kind: string, value?: mixed}  $node
     */
    private static function parseScalar(array $node): int
    {
        if ($node['kind'] === 'number') {
            return self::normalizeMonth((int) $node['value']);
        }

        if ($node['kind'] === 'string') {
            $raw = trim((string) $node['value']);
            if ($raw === '') {
                throw new TqlException('Mês inválido na consulta.');
            }

            if (ctype_digit($raw)) {
                return self::normalizeMonth((int) $raw);
            }

            $key = mb_strtolower($raw);
            if (isset(self::PT_NAMES[$key])) {
                return self::PT_NAMES[$key];
            }

            throw new TqlException("Mês não reconhecido: '{$raw}'.");
        }

        throw new TqlException('Valor de mês inválido na consulta.');
    }

    private static function normalizeMonth(int $month): int
    {
        if ($month < 1 || $month > 12) {
            throw new TqlException('O mês deve estar entre 1 e 12.');
        }

        return $month;
    }
}
