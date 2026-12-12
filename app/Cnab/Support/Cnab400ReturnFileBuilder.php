<?php

namespace App\Cnab\Support;

/**
 * Gera arquivos CNAB 400 de retorno fictícios compatíveis com eduardokum/laravel-boleto 0.1.
 *
 * Posições 1-based, alinhadas aos parsers em vendor/eduardokum/laravel-boleto/src/Cnab/Retorno/Banco/.
 */
final class Cnab400ReturnFileBuilder
{
    /** @var array<string, array{nosso: array{0: int, 1: int}, ocorrencia: array{0: int, 1: int}, valor: array{0: int, 1: int}}> */
    private const BANK_LAYOUTS = [
        '001' => ['nosso' => [64, 80], 'ocorrencia' => [109, 110], 'valor' => [254, 266]],
        '237' => ['nosso' => [71, 82], 'ocorrencia' => [109, 110], 'valor' => [254, 266]],
        '341' => ['nosso' => [86, 93], 'ocorrencia' => [109, 110], 'valor' => [254, 266]],
        '033' => ['nosso' => [63, 70], 'ocorrencia' => [109, 110], 'valor' => [254, 266]],
        '104' => ['nosso' => [63, 73], 'ocorrencia' => [109, 110], 'valor' => [254, 266]],
        '399' => ['nosso' => [63, 73], 'ocorrencia' => [109, 110], 'valor' => [254, 266]],
    ];

    /**
     * @param  list<array{our_number: string, occurrence: string, amount?: float}>  $items
     */
    public static function build(string $bankCode, array $items, string $beneficiaryName = 'GESTAO HUB DEMO'): string
    {
        $bankCode = str_pad(preg_replace('/\D/', '', $bankCode) ?? '', 3, '0', STR_PAD_LEFT);
        $layout = self::BANK_LAYOUTS[$bankCode] ?? null;

        if ($layout === null) {
            throw new \InvalidArgumentException("Banco {$bankCode} sem layout de retorno CNAB 400 na lib.");
        }

        $lines = [self::headerLine($bankCode, $beneficiaryName)];

        foreach ($items as $item) {
            $lines[] = self::detailLine(
                $bankCode,
                $layout,
                (string) $item['our_number'],
                (string) $item['occurrence'],
                (float) ($item['amount'] ?? 0),
            );
        }

        $lines[] = self::trailerLine(count($items));

        return implode("\r\n", $lines)."\r\n";
    }

    public static function supports(string $bankCode): bool
    {
        $bankCode = str_pad(preg_replace('/\D/', '', $bankCode) ?? '', 3, '0', STR_PAD_LEFT);

        return isset(self::BANK_LAYOUTS[$bankCode]);
    }

    /**
     * Normaliza nosso número para caber no campo do retorno (só dígitos, padded).
     */
    public static function normalizeOurNumberForReturn(string $bankCode, string $ourNumber): string
    {
        $bankCode = str_pad(preg_replace('/\D/', '', $bankCode) ?? '', 3, '0', STR_PAD_LEFT);
        $layout = self::BANK_LAYOUTS[$bankCode];
        $length = $layout['nosso'][1] - $layout['nosso'][0] + 1;
        $digits = preg_replace('/\D/', '', $ourNumber) ?? '';

        return str_pad(substr($digits, -$length), $length, '0', STR_PAD_LEFT);
    }

    private static function headerLine(string $bankCode, string $beneficiaryName): string
    {
        $line = str_repeat(' ', 400);
        $line = self::put($line, 1, 1, '0');
        $line = self::put($line, 2, 2, '2');
        $line = self::put($line, 3, 9, 'RETORNO');
        $line = self::put($line, 10, 11, '01');
        $line = self::put($line, 12, 26, 'COBRANCA');
        $line = self::put($line, 47, 76, $beneficiaryName);
        $line = self::put($line, 77, 79, $bankCode);
        $line = self::put($line, 80, 94, self::bankName($bankCode));
        $line = self::put($line, 95, 100, now()->format('dmy'));
        $line = self::put($line, 395, 400, '000001');

        return $line;
    }

    /**
     * @param  array{nosso: array{0: int, 1: int}, ocorrencia: array{0: int, 1: int}, valor: array{0: int, 1: int}}  $layout
     */
    private static function detailLine(string $bankCode, array $layout, string $ourNumber, string $occurrence, float $amount): string
    {
        $line = str_repeat('0', 400);
        $line = self::put($line, 1, 1, '1');
        $nossoLength = $layout['nosso'][1] - $layout['nosso'][0] + 1;
        $nossoField = str_pad(substr(preg_replace('/\D/', '', $ourNumber) ?? '', -$nossoLength), $nossoLength, '0', STR_PAD_LEFT);
        $line = self::put($line, $layout['nosso'][0], $layout['nosso'][1], $nossoField);
        $line = self::put($line, $layout['ocorrencia'][0], $layout['ocorrencia'][1], $occurrence);
        $line = self::put($line, 111, 116, now()->format('dmy'));
        $line = self::put($line, 147, 152, now()->addDays(10)->format('dmy'));
        $valorCentavos = str_pad((string) (int) round($amount * 100), 13, '0', STR_PAD_LEFT);
        $line = self::put($line, 153, 165, $valorCentavos);
        $line = self::put($line, 176, 188, '0000000000000');
        $line = self::put($line, $layout['valor'][0], $layout['valor'][1], $valorCentavos);
        $line = self::put($line, 267, 279, '0000000000000');
        $line = self::put($line, 296, 301, now()->format('dmy'));
        $line = self::put($line, 395, 400, '000001');

        // HSBC: lib 0.1 usa get(liquidacaoCodigo, 'XX') sem fallback na chave XX.
        if ($bankCode === '399' && in_array($occurrence, ['06', '07', '15', '16', '31', '32', '33', '36', '38', '39'], true)) {
            $line = self::put($line, 36, 36, '1');
        }

        return $line;
    }

    private static function trailerLine(int $detailCount): string
    {
        $line = str_repeat('0', 400);
        $line = self::put($line, 1, 1, '9');
        $line = self::put($line, 18, 25, str_pad((string) $detailCount, 8, '0', STR_PAD_LEFT));
        $line = self::put($line, 26, 39, '00000000000000');
        $line = self::put($line, 395, 400, str_pad((string) ($detailCount + 2), 6, '0', STR_PAD_LEFT));

        return $line;
    }

    private static function put(string $line, int $start, int $end, string $value): string
    {
        $length = $end - $start + 1;
        $value = mb_substr(str_pad($value, $length, ' ', STR_PAD_RIGHT), 0, $length);

        return substr($line, 0, $start - 1).$value.substr($line, $end);
    }

    private static function bankName(string $bankCode): string
    {
        return match ($bankCode) {
            '001' => 'Banco do Brasil',
            '237' => 'Bradesco',
            '341' => 'Itau',
            '033' => 'Santander',
            '104' => 'Caixa',
            '399' => 'HSBC',
            default => 'Banco',
        };
    }
}
