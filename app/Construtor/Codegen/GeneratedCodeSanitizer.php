<?php

namespace App\Construtor\Codegen;

class GeneratedCodeSanitizer
{
    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    public function sanitizeFiles(array $files): array
    {
        $sanitized = [];

        foreach ($files as $path => $content) {
            $sanitized[$path] = $this->isSourceFile($path)
                ? $this->sanitizeSource($content)
                : $content;
        }

        return $sanitized;
    }

    public function sanitizeSource(string $content): string
    {
        $content = preg_replace(
            "/import\s+ConfirmDialog\s+from\s+['\"]@\/Components\/ConfirmDialog['\"];?\s*\n?/",
            "import { useConfirm } from '@/Components/ConfirmDialog';\n",
            $content,
        ) ?? $content;

        $content = preg_replace_callback(
            '/from\s+([\'"])([^\'"]+)\1/',
            function (array $matches): string {
                return 'from '.$matches[1].$this->normalizeImportPath($matches[2]).$matches[1];
            },
            $content,
        ) ?? $content;

        $content = preg_replace_callback(
            '/import\s+([\'"])([^\'"]+)\1/',
            function (array $matches): string {
                return 'import '.$matches[1].$this->normalizeImportPath($matches[2]).$matches[1];
            },
            $content,
        ) ?? $content;

        $content = $this->replaceUnsafeMoneyFormatting($content);
        $content = $this->unwrapMetricFormatMoney($content);
        $content = $this->replaceHardcodedCashFlowWindow($content);
        $content = $this->replaceCashFlowDateField($content);
        $content = $this->replaceUnsafeDateFormatting($content);
        $content = $this->wrapInlineChartSeriesMaps($content);
        $content = $this->replaceUnsafeMapCalls($content);
        $content = $this->replaceNativeInputs($content);
        $content = $this->stripInvalidBarrelImports($content);

        return $this->ensureKitImports($content);
    }

    /**
     * Metric com format="currency" já formata — value={formatMoney(x)} vira "—" no card.
     * Usa leitura balanceada de parênteses para não quebrar em reduce(...).
     */
    private function unwrapMetricFormatMoney(string $content): string
    {
        $needle = 'value={formatMoney(';
        $offset = 0;
        $output = '';

        while (($pos = strpos($content, $needle, $offset)) !== false) {
            $output .= substr($content, $offset, $pos - $offset);
            $argStart = $pos + strlen($needle);
            $argument = $this->readBalancedParens($content, $argStart);

            if ($argument === null) {
                $output .= $needle;
                $offset = $argStart;

                continue;
            }

            $after = $argStart + strlen($argument);
            if (($content[$after] ?? '') === ')') {
                $after++;
            }

            $output .= 'value={'.trim($argument).'}';
            $offset = $after;
        }

        $output .= substr($content, $offset);

        return $output;
    }

    /**
     * Cash-flow com from/to em 2020–2024 deixa o gráfico vazio no demo atual.
     * Troca por janela relativa dos últimos 12 meses.
     */
    private function replaceHardcodedCashFlowWindow(string $content): string
    {
        if (! str_contains($content, 'cash-flow')) {
            return $content;
        }

        $replaced = preg_replace(
            '/(path\s*:\s*[\'"]\/api\/v1\/cash-flow[\'"][\s\S]{0,240}?query\s*:\s*\{)([^}]*)(\})/u',
            '$1 from: new Date(new Date().setMonth(new Date().getMonth() - 12)).toISOString().slice(0, 10), to: new Date().toISOString().slice(0, 10) $3',
            $content,
            1,
        );

        return is_string($replaced) ? $replaced : $content;
    }

    /**
     * API de cash-flow usa entry_date — item.date / row.date ficam undefined.
     */
    private function replaceCashFlowDateField(string $content): string
    {
        if (! str_contains($content, 'cash-flow') && ! str_contains($content, 'cashFlow')) {
            return $content;
        }

        return preg_replace(
            '/\b(item|row|entry|movement|mov)\.date\b/',
            '$1.entry_date',
            $content,
        ) ?? $content;
    }

    private function readBalancedParens(string $content, int $start): ?string
    {
        $length = strlen($content);
        $depth = 1;
        $index = $start;

        while ($index < $length) {
            $char = $content[$index];

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;

                if ($depth === 0) {
                    return substr($content, $start, $index - $start);
                }
            }

            $index++;
        }

        return null;
    }

    /**
     * Chart com series={rows.map(...)} sem agregação é rejeitado pelo quality gate.
     * Envolve o map com topNWithOthers e garante o import do utilitário.
     */
    private function wrapInlineChartSeriesMaps(string $content): string
    {
        if (! preg_match('/<\s*Chart\b/', $content)) {
            return $content;
        }

        $offset = 0;
        $output = '';
        $wrapped = false;

        while (($pos = strpos($content, 'series={', $offset)) !== false) {
            $output .= substr($content, $offset, $pos - $offset);
            $exprStart = $pos + strlen('series={');
            $expression = $this->readBalancedExpression($content, $exprStart);

            if ($expression === null) {
                $output .= 'series={';
                $offset = $exprStart;

                continue;
            }

            $needsWrap = str_contains($expression, '.map(')
                && ! str_contains($expression, 'topNWithOthers(')
                && ! str_contains($expression, 'groupByPeriod(');

            if ($needsWrap) {
                $output .= 'series={topNWithOthers('.$expression.')}';
                $wrapped = true;
            } else {
                $output .= 'series={'.$expression.'}';
            }

            $offset = $exprStart + strlen($expression) + 1;
        }

        $output .= substr($content, $offset);

        if (! $wrapped && ! str_contains($output, 'topNWithOthers(')) {
            return $content;
        }

        if (str_contains($output, 'topNWithOthers(') && ! $this->hasImportFor($output, 'topNWithOthers')) {
            $import = "import { topNWithOthers } from '@/utils/construtorDataQuality';\n";

            if (preg_match('/^(?:import[^\n]+\n)+/', $output, $matches)) {
                return $matches[0].$import.substr($output, strlen($matches[0]));
            }

            return $import.$output;
        }

        return $output;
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

    /**
     * Valores monetários da API v1 vêm como string decimal — .toFixed quebra no preview.
     */
    private function replaceUnsafeMoneyFormatting(string $content): string
    {
        $content = preg_replace(
            '/R\$\s*\{(\w+(?:\.\w+)*)\.toFixed\s*\(\s*2\s*\)\}/',
            '{formatMoney($1)}',
            $content,
        ) ?? $content;

        $content = preg_replace(
            '/\{(\w+(?:\.\w+)*)\.toFixed\s*\(\s*2\s*\)\}/',
            '{formatMoney($1)}',
            $content,
        ) ?? $content;

        if (str_contains($content, 'formatMoney(') && ! $this->hasImportFor($content, 'formatMoney')) {
            $import = "import { formatMoney } from '@/utils/money';\n";

            if (preg_match('/^(?:import[^\n]+\n)+/', $content, $matches)) {
                return $matches[0].$import.substr($content, strlen($matches[0]));
            }

            return $import.$content;
        }

        return $content;
    }

    /**
     * `new Date(x).toLocaleDateString()` gera "Invalid Date" no preview.
     */
    private function replaceUnsafeDateFormatting(string $content): string
    {
        $content = preg_replace(
            '/new\s+Date\s*\(\s*([^)]+)\s*\)\s*\.\s*toLocale(?:DateString|String)\s*\(\s*\)/',
            'formatDateTime($1)',
            $content,
        ) ?? $content;

        if (str_contains($content, 'formatDateTime(') && ! $this->hasImportFor($content, 'formatDateTime')) {
            $import = "import { formatDateTime } from '@/utils/datetime';\n";

            if (preg_match('/^(?:import[^\n]+\n)+/', $content, $matches)) {
                return $matches[0].$import.substr($content, strlen($matches[0]));
            }

            return $import.$content;
        }

        return $content;
    }

    /**
     * Converte <input> visível em TextInput — o validador rejeita input nativo.
     */
    private function replaceNativeInputs(string $content): string
    {
        if (! preg_match('/<input\b(?![^>]*type=["\']hidden["\'])/', $content)) {
            return $content;
        }

        return preg_replace(
            '/<input\b(?![^>]*type=["\']hidden["\'])/',
            '<TextInput',
            $content,
        ) ?? $content;
    }

    /**
     * A IA às vezes gera `foo.map(...)` em dados que podem vir indefinidos
     * da API. No preview isso derruba a renderização inteira.
     */
    private function replaceUnsafeMapCalls(string $content): string
    {
        return preg_replace(
            '/(?<!\?)\b([A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*)\.map\(/',
            '($1 ?? []).map(',
            $content,
        ) ?? $content;
    }

    /**
     * A IA usa o componente no JSX e esquece o import — o preview quebra com
     * "CompactFormModal is not defined". Completa o import do kit.
     */
    /**
     * Símbolos que a IA inventa no barrel @/Components (ex.: LoadingSpinner).
     */
    private function stripInvalidBarrelImports(string $content): string
    {
        $invalid = ['LoadingSpinner', 'Spinner', 'Loader'];

        return preg_replace_callback(
            "/import\\s*\\{([^}]+)\\}\\s*from\\s*['\"]@\\/Components['\"];?/",
            function (array $matches) use ($invalid): string {
                $names = array_map('trim', explode(',', $matches[1]));
                $filtered = array_values(array_filter($names, static fn (string $name): bool => ! in_array($name, $invalid, true)));

                if ($filtered === []) {
                    return '';
                }

                return 'import { '.implode(', ', $filtered)." } from '@/Components';";
            },
            $content,
        ) ?? $content;
    }

    private function ensureKitImports(string $content): string
    {
        $missing = [];

        $defaults = [
            'CompactFormModal' => "import CompactFormModal from '@/Components/CompactFormModal';",
            'ModuleTabsShell' => "import ModuleTabsShell from '@/Components/ModuleTabsShell';",
            'DataTable' => "import DataTable from '@/Components/DataTable';",
            'Metric' => "import { Metric } from '@/Components/Metric';",
            'Chart' => "import { Chart } from '@/Components/Chart';",
            'SecondaryButton' => "import SecondaryButton from '@/Components/SecondaryButton';",
            'PrimaryButton' => "import PrimaryButton from '@/Components/PrimaryButton';",
            'DangerButton' => "import DangerButton from '@/Components/DangerButton';",
            'TextInput' => "import TextInput from '@/Components/TextInput';",
            'InputLabel' => "import InputLabel from '@/Components/InputLabel';",
            'InputError' => "import InputError from '@/Components/InputError';",
            'Checkbox' => "import Checkbox from '@/Components/Checkbox';",
            'EmptyState' => "import EmptyState from '@/Components/EmptyState';",
            'SearchSelect' => "import SearchSelect from '@/Components/Form/SearchSelect';",
            'StatusBadge' => "import StatusBadge from '@/Components/StatusBadge';",
            'FormField' => "import FormField from '@/Components/Form/FormField';",
            'MaskedInput' => "import MaskedInput from '@/Components/Form/MaskedInput';",
        ];

        foreach ($defaults as $name => $importLine) {
            if (! preg_match('/<'.$name.'\b/', $content)) {
                continue;
            }

            if ($this->hasImportFor($content, $name)) {
                continue;
            }

            $missing[$name] = $importLine;
        }

        if ($missing === []) {
            return $content;
        }

        if (preg_match("/import\\s*\\{([^}]+)\\}\\s*from\\s*['\"]@\\/Components['\"]/", $content, $matches)) {
            $names = array_map('trim', explode(',', $matches[1]));
            foreach (array_keys($missing) as $name) {
                if (! in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }

            return preg_replace(
                "/import\\s*\\{[^}]+\\}\\s*from\\s*['\"]@\\/Components['\"]/",
                'import { '.implode(', ', $names).' } from \'@/Components\'',
                $content,
                1,
            ) ?? $content;
        }

        $block = implode("\n", array_values($missing))."\n";

        if (preg_match('/^(?:import[^\n]+\n)+/', $content, $matches)) {
            return $matches[0].$block.substr($content, strlen($matches[0]));
        }

        return $block.$content;
    }

    private function hasImportFor(string $content, string $name): bool
    {
        return preg_match('/import\s+'.$name.'\b/', $content) === 1
            || preg_match('/import\s*\{[^}]*\b'.$name.'\b/', $content) === 1;
    }

    public function normalizeImportPath(string $import): string
    {
        return str_replace('\\/', '/', $import);
    }

    private function isSourceFile(string $path): bool
    {
        return str_ends_with($path, '.tsx')
            || str_ends_with($path, '.ts')
            || str_ends_with($path, '.jsx')
            || str_ends_with($path, '.js');
    }
}
