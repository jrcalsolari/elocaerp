<?php

namespace App\Construtor\Codegen;

final class GeneratedInsightQualityValidator
{
    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    public function validate(array $files): array
    {
        $errors = [];

        foreach ($files as $path => $content) {
            if (! str_ends_with($path, '.tsx') && ! str_ends_with($path, '.jsx')) {
                continue;
            }

            $errors = array_merge($errors, $this->validateSource($content, $path));
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function validateSource(string $content, string $path): array
    {
        $errors = [];

        if (preg_match_all('/label\s*:\s*[\'"]Outros?[\'"]/iu', $content, $matches) > 1) {
            $errors[] = "Série em {$path} repete rótulo genérico \"Outro(s)\". Consolide a cauda em um único item \"Outros\".";
        }

        if (preg_match('/\?\?\s*[\'"]Outros?[\'"]/iu', $content) === 1 && preg_match('/topNWithOthers|safeLabel/u', $content) !== 1) {
            $errors[] = "Rótulos em {$path} usam fallback genérico \"Outro(s)\" sem normalização. Use utilitários de qualidade de dados (safeLabel/topNWithOthers).";
        }

        if ($this->hasRawInlineSeriesMap($content) && ! $this->hasSeriesNormalization($content)) {
            $errors[] = "Chart em {$path} monta série direto de map sem agregação/normalização. Use topNWithOthers/groupByPeriod (ou agregue com reduce/Object.entries) antes de renderizar.";
        }

        if (preg_match('/<\s*Metric\b[\s\S]{0,400}?value=\{\s*formatMoney\s*\(/u', $content) === 1) {
            $errors[] = "Metric em {$path} usa value={formatMoney(...)} — o card fica \"—\". Passe o número bruto e format=\"currency\".";
        }

        if (
            (str_contains($content, 'cash-flow') || str_contains($content, 'cashFlow'))
            && preg_match('/from\s*:\s*[\'"]20(1\d|2[0-4])-/u', $content) === 1
        ) {
            $errors[] = "Cash-flow em {$path} filtra ano fixo antigo (ex.: 2023). Use janela relativa dos últimos 12 meses.";
        }

        if (
            (str_contains($content, 'cash-flow') || str_contains($content, 'cashFlow'))
            && preg_match('/\b(item|row|entry|movement|mov)\.date\b/', $content) === 1
        ) {
            $errors[] = "Cash-flow em {$path} usa campo `.date` — a API expõe `entry_date`.";
        }

        return $errors;
    }

    private function hasRawInlineSeriesMap(string $content): bool
    {
        $offset = 0;

        while (($pos = strpos($content, 'series={', $offset)) !== false) {
            $start = $pos + strlen('series={');
            $expression = $this->readBalancedExpression($content, $start);

            if ($expression === null) {
                break;
            }

            $isRawMap = str_contains($expression, '.map(')
                && ! str_contains($expression, 'topNWithOthers(')
                && ! str_contains($expression, 'groupByPeriod(');

            if ($isRawMap) {
                return true;
            }

            $offset = $start + strlen($expression) + 1;
        }

        return false;
    }

    private function hasSeriesNormalization(string $content): bool
    {
        return preg_match('/topNWithOthers|groupByPeriod|safeLabel|\.reduce\s*\(|Object\.entries\s*\(/u', $content) === 1;
    }

    private function readBalancedExpression(string $content, int $start): ?string
    {
        $length = strlen($content);
        $depth = 1;
        $index = $start;

        while ($index < $length) {
            $char = $content[$index];

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;

                if ($depth === 0) {
                    return substr($content, $start, $index - $start);
                }
            }

            $index++;
        }

        return null;
    }
}
