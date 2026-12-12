<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Formata datas de calendário (Y-m-d) para pt-BR sem deslocar fuso.
 */
final class CalendarDate
{
    public static function formatBr(mixed $value, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }

        if ($value instanceof DateTimeInterface) {
            return sprintf(
                '%02d/%02d/%04d',
                (int) $value->format('d'),
                (int) $value->format('m'),
                (int) $value->format('Y'),
            );
        }

        $raw = trim((string) $value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $matches) === 1) {
            return sprintf('%s/%s/%s', $matches[3], $matches[2], $matches[1]);
        }

        try {
            return Carbon::parse($raw)->format('d/m/Y');
        } catch (\Throwable) {
            return $raw;
        }
    }
}
