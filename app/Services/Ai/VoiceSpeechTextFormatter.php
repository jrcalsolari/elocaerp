<?php

namespace App\Services\Ai;

use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Support\Number;

class VoiceSpeechTextFormatter
{
    /** @var array<string, string> */
    private const DIGIT_WORDS = [
        '0' => 'zero',
        '1' => 'um',
        '2' => 'dois',
        '3' => 'três',
        '4' => 'quatro',
        '5' => 'cinco',
        '6' => 'seis',
        '7' => 'sete',
        '8' => 'oito',
        '9' => 'nove',
    ];

    /** @var array<int, string> */
    private const MONTHS = [
        1 => 'janeiro',
        2 => 'fevereiro',
        3 => 'março',
        4 => 'abril',
        5 => 'maio',
        6 => 'junho',
        7 => 'julho',
        8 => 'agosto',
        9 => 'setembro',
        10 => 'outubro',
        11 => 'novembro',
        12 => 'dezembro',
    ];

    public function format(string $text): string
    {
        $text = $this->formatMoney($text);
        $text = $this->formatIdentifiers($text);

        return $this->formatRemainingNumbers($text);
    }

    private function formatMoney(string $text): string
    {
        $text = preg_replace_callback(
            '/R\$\s*([\d.]+(?:,\d{1,2})?)/u',
            fn (array $matches) => $this->spellMoney($this->parseBrazilianNumber($matches[1]) ?? 0.0),
            $text,
        ) ?? $text;

        return preg_replace_callback(
            '/\b([\d.]+(?:,\d{1,2})?)\s*reais\b/iu',
            function (array $matches): string {
                $amount = $this->parseBrazilianNumber($matches[1]);

                if ($amount === null) {
                    return $matches[0];
                }

                return $this->spellMoney($amount);
            },
            $text,
        ) ?? $text;
    }

    private function formatIdentifiers(string $text): string
    {
        $text = preg_replace_callback(
            '/\b(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})\b/u',
            fn (array $matches) => $this->spellCnpj($matches[1]),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(\d{2}\.\d{3}\.\d{3}\/[\d.-]+)\b/u',
            fn (array $matches) => $this->spellLooseDocument($matches[1]),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(\d{3}\.\d{3}\.\d{3}-\d{2})\b/u',
            fn (array $matches) => $this->spellCpf($matches[1]),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(\d{5}-\d{3})\b/u',
            fn (array $matches) => $this->spellCep($matches[1]),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\(\d{2}\)\s*\d{4,5}-?\d{4}\b/u',
            fn (array $matches) => $this->spellPhone($matches[0]),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(?:CNPJ|CPF|CEP|telefone)\s*[:\s]?\s*([\d.\s()\/\-]{8,})/iu',
            function (array $matches): string {
                $label = trim(substr($matches[0], 0, strpos($matches[0], $matches[1])));
                $value = trim($matches[1]);

                return rtrim($label).' '.$this->spellLooseDocument($value);
            },
            $text,
        ) ?? $text;

        return $text;
    }

    private function formatRemainingNumbers(string $text): string
    {
        $text = preg_replace_callback(
            '/#(\d+)\b/u',
            fn (array $matches) => 'número '.$this->spellInteger((int) $matches[1]),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(\d{4})-(\d{2})-(\d{2})\b/u',
            fn (array $matches) => $this->spellDate(
                (int) $matches[3],
                (int) $matches[2],
                (int) $matches[1],
            ),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(\d{1,2})\/(\d{1,2})\/(\d{2,4})\b/u',
            fn (array $matches) => $this->spellDate(
                (int) $matches[1],
                (int) $matches[2],
                (int) $matches[3],
            ),
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b(\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+,\d{1,2})\b/u',
            function (array $matches): string {
                $amount = $this->parseBrazilianNumber($matches[1]);

                if ($amount === null) {
                    return $matches[0];
                }

                if (preg_match('/,\d{1,2}$/', $matches[1])) {
                    return $this->spellMoney($amount);
                }

                return $this->spellInteger((int) round($amount));
            },
            $text,
        ) ?? $text;

        return preg_replace_callback(
            '/\b(\d++)(?!\.\s)(?!\.\d)(?![\/\-]\d)/u',
            fn (array $matches) => $this->spellInteger((int) $matches[1]),
            $text,
        ) ?? $text;
    }

    private function spellInteger(int $value): string
    {
        return Number::spell($value, 'pt_BR');
    }

    private function spellDate(int $day, int $month, int $year): string
    {
        if ($year < 100) {
            $year += $year >= 70 ? 1900 : 2000;
        }

        $monthName = self::MONTHS[$month] ?? $this->spellInteger($month);

        return $this->spellInteger($day).' de '.$monthName.' de '.$this->spellInteger($year);
    }

    private function spellCnpj(string $value): string
    {
        if (! preg_match('/^(\d{2})\.(\d{3})\.(\d{3})\/(\d{4})-(\d{2})$/', $value, $matches)) {
            return $this->spellLooseDocument($value);
        }

        return $this->joinSpokenSegments([
            $this->spellSegment($matches[1]),
            $this->spellSegment($matches[2]),
            $this->spellSegment($matches[3]),
            'barra',
            $this->spellSegment($matches[4]),
            'traço',
            $this->spellSegment($matches[5]),
        ]);
    }

    private function spellCpf(string $value): string
    {
        if (! preg_match('/^(\d{3})\.(\d{3})\.(\d{3})-(\d{2})$/', $value, $matches)) {
            return $this->spellLooseDocument($value);
        }

        return $this->joinSpokenSegments([
            $this->spellSegment($matches[1]),
            $this->spellSegment($matches[2]),
            $this->spellSegment($matches[3]),
            'traço',
            $this->spellSegment($matches[4]),
        ]);
    }

    private function spellCep(string $value): string
    {
        if (! preg_match('/^(\d{5})-(\d{3})$/', $value, $matches)) {
            return $this->spellLooseDocument($value);
        }

        return $this->joinSpokenSegments([
            $this->spellSegment($matches[1]),
            'traço',
            $this->spellSegment($matches[2]),
        ]);
    }

    private function spellPhone(string $value): string
    {
        $digits = BrazilianInputNormalizer::digitsOnly($value) ?? '';

        if ($digits === '') {
            return $value;
        }

        if (strlen($digits) <= 2) {
            return $this->spellSegment($digits);
        }

        $ddd = substr($digits, 0, 2);
        $number = substr($digits, 2);

        return $this->spellSegment($ddd).' '.$this->spellDigitsSpaced($number);
    }

    private function spellLooseDocument(string $value): string
    {
        $parts = preg_split('/([\/\-])/', $value, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$value];
        $spoken = [];

        foreach ($parts as $part) {
            if ($part === '/') {
                $spoken[] = 'barra';

                continue;
            }

            if ($part === '-') {
                $spoken[] = 'traço';

                continue;
            }

            $segmentDigits = BrazilianInputNormalizer::digitsOnly($part);

            if ($segmentDigits === null || $segmentDigits === '') {
                continue;
            }

            if (str_contains($part, '.')) {
                foreach (explode('.', $part) as $group) {
                    $groupDigits = BrazilianInputNormalizer::digitsOnly($group);

                    if ($groupDigits !== null && $groupDigits !== '') {
                        $spoken[] = $this->spellSegment($groupDigits);
                    }
                }

                continue;
            }

            $spoken[] = $this->spellSegment($segmentDigits);
        }

        return $this->joinSpokenSegments($spoken);
    }

    private function spellSegment(string $segment): string
    {
        $digits = BrazilianInputNormalizer::digitsOnly($segment) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return $this->spellDigitsSpaced($digits);
        }

        return Number::spell((int) $digits, 'pt_BR');
    }

    private function spellDigitsSpaced(string $digits): string
    {
        $digits = BrazilianInputNormalizer::digitsOnly($digits) ?? '';

        if ($digits === '') {
            return '';
        }

        $words = array_map(
            fn (string $digit) => self::DIGIT_WORDS[$digit] ?? $digit,
            str_split($digits),
        );

        return implode(' ', $words);
    }

    /**
     * @param  array<int, string>  $segments
     */
    private function joinSpokenSegments(array $segments): string
    {
        return implode(', ', array_values(array_filter($segments)));
    }

    private function spellDigits(string $digits): string
    {
        return $this->spellDigitsSpaced($digits);
    }

    private function parseBrazilianNumber(string $raw): ?float
    {
        $raw = trim($raw);

        if ($raw === '' || ! preg_match('/^([\d.]+)(?:,(\d{1,2}))?$/', $raw, $matches)) {
            return null;
        }

        $integer = str_replace('.', '', $matches[1]);

        if ($integer === '') {
            return null;
        }

        $cents = isset($matches[2]) ? str_pad($matches[2], 2, '0', STR_PAD_RIGHT) : '00';

        return (float) ($integer.'.'.$cents);
    }

    private function spellMoney(float $amount): string
    {
        $amount = round($amount, 2);
        $reais = (int) floor($amount);
        $centavos = (int) round(($amount - $reais) * 100);

        if ($centavos === 100) {
            $reais += 1;
            $centavos = 0;
        }

        if ($reais === 0 && $centavos === 0) {
            return 'zero reais';
        }

        $parts = [];

        if ($reais > 0) {
            $parts[] = Number::spell($reais, 'pt_BR').($reais === 1 ? ' real' : ' reais');
        }

        if ($centavos > 0) {
            $parts[] = Number::spell($centavos, 'pt_BR').($centavos === 1 ? ' centavo' : ' centavos');
        }

        if (count($parts) === 2) {
            return $parts[0].' e '.$parts[1];
        }

        return $parts[0];
    }
}
