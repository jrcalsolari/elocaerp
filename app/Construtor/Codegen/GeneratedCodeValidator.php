<?php

namespace App\Construtor\Codegen;

class GeneratedCodeValidator
{
    public function __construct(
        private readonly GeneratedCodeSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    public function validate(array $files): array
    {
        $errors = [];

        foreach ($files as $path => $content) {
            if (! str_ends_with($path, '.tsx') && ! str_ends_with($path, '.ts') && ! str_ends_with($path, '.jsx') && ! str_ends_with($path, '.json')) {
                $errors[] = "Extensão não permitida: {$path}";

                continue;
            }

            if (str_ends_with($path, '.json')) {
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

        foreach (config('construtor.codegen.forbidden_patterns', []) as $pattern) {
            if (stripos($content, $pattern) !== false) {
                $errors[] = "Padrão proibido \"{$pattern}\" em {$path}.";
            }
        }

        foreach ($this->disallowedImports($content) as $import) {
            $errors[] = "Import não permitido \"{$import}\" em {$path}. Use @/Components/*, requestApi ou imports relativos da própria página.";
        }

        if (preg_match('/@inertiajs\/react/', $content) && preg_match('/router\.(post|put|patch|delete)/', $content)) {
            $errors[] = "Mutações via Inertia router proibidas em {$path}. Use requestApi.";
        }

        $errors = array_merge($errors, $this->validateChartContract($content, $path));
        $errors = array_merge($errors, $this->validateDashboardState($content, $path));
        $errors = array_merge($errors, $this->validateVisualKit($content, $path));
        $errors = array_merge($errors, $this->validateErpFieldContracts($content, $path));

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function disallowedImports(string $content): array
    {
        if (! preg_match_all('/from\s+[\'"]([^\'"]+)[\'"]/', $content, $matches)) {
            return [];
        }

        $blocked = [];

        foreach ($matches[1] as $import) {
            if (! $this->isAllowedImport($import)) {
                $blocked[] = $import;
            }
        }

        return array_values(array_unique($blocked));
    }

    private function isAllowedImport(string $import): bool
    {
        $import = $this->sanitizer->normalizeImportPath($import);

        if ($import === 'react' || str_starts_with($import, 'react/')) {
            return true;
        }

        if (str_starts_with($import, '.')) {
            return true;
        }

        foreach (config('construtor.codegen.allowed_imports', []) as $allowed) {
            if ($allowed === $import) {
                return true;
            }

            if (str_ends_with($allowed, '/*')) {
                $prefix = rtrim($allowed, '*');

                if (str_starts_with($import, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function validateChartContract(string $content, string $path): array
    {
        if (! preg_match('/<Chart\b/', $content)) {
            return [];
        }

        if (preg_match('/<Chart\b[\s\S]{0,1200}?series=\{\[\s*\{\s*name\s*:/', $content)) {
            return ["Chart em {$path} deve usar series={[{ label, value }]} — não o formato Highcharts { name, data: [] }."];
        }

        if (preg_match('/<Chart\b[\s\S]{0,1200}?data:\s*\[/', $content)) {
            return ["Chart em {$path} deve usar series={[{ label, value }]} — arrays em data: [] são Highcharts."];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function validateDashboardState(string $content, string $path): array
    {
        if (! str_contains($content, 'requestApi(')) {
            return [];
        }

        $rendersData = preg_match('/<(Chart|Metric)\b/', $content) === 1;

        if (! $rendersData) {
            return [];
        }

        if (! preg_match('/useState\s*\(/', $content) || ! preg_match('/set[A-Z][A-Za-z0-9_]*\s*\(/', $content)) {
            return ["Dashboard em {$path} deve gravar o requestApi em useState e passar o state a Metric/Chart."];
        }

        if (preg_match('/<(Metric|Chart)\b[^>]*value=\{\s*\d+/', $content)) {
            return ["Métrica/gráfico em {$path} não pode usar valor numérico fixo quando há requestApi — use o state da API."];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function validateVisualKit(string $content, string $path): array
    {
        $errors = [];

        if (preg_match('/<(table|thead|tbody|th|td)[\s>]/', $content)) {
            $errors[] = "Listagem em {$path} deve usar DataTable de @/Components/DataTable — não tabela HTML nativa.";
        }

        if (preg_match('/(?:function|const)\s+MetricCard\b/', $content)) {
            $errors[] = "Use Metric de @/Components/Metric em {$path} — não crie MetricCard local.";
        }

        if (preg_match('/(?:function|const)\s+(BarChart|PieChart|LineChart)\b/', $content)) {
            $errors[] = "Use Chart de @/Components/Chart em {$path} — não crie gráfico local.";
        }

        if (preg_match('/<button\b/', $content)) {
            $errors[] = "Botões em {$path} devem ser PrimaryButton, SecondaryButton ou DangerButton — não <button> nativo.";
        }

        if (preg_match('/<input\b(?![^>]*type=["\']hidden["\'])/', $content)) {
            $errors[] = "Campos em {$path} devem usar TextInput (ou Checkbox) — não <input> nativo.";
        }

        if (preg_match('/\bfixed\b[\s\S]{0,120}\binset-0\b/', $content)) {
            $errors[] = "Modal em {$path} deve usar CompactFormModal — não overlay caseiro (fixed inset-0).";
        }

        if (preg_match('/chartType=["\'](?:area|column|donut|doughnut|areaspline)["\']/', $content)) {
            $errors[] = "Chart em {$path} só aceita chartType pie, bar ou line.";
        }

        if (preg_match('/<CompactFormModal\b/', $content)
            && ! preg_match('/import\s+CompactFormModal\b/', $content)
            && ! preg_match('/import\s*\{[^}]*\bCompactFormModal\b/', $content)
        ) {
            $errors[] = "Importe CompactFormModal de @/Components/CompactFormModal em {$path} — o componente está em uso sem import.";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function validateErpFieldContracts(string $content, string $path): array
    {
        $errors = [];

        if (preg_match('/new\s+Date\s*\([^)]*\)\s*\.\s*toLocale(?:DateString|String)\s*\(/', $content)) {
            $errors[] = "Datas em {$path} devem usar formatDateTime/formatDate de @/utils/datetime — não new Date().toLocaleDateString().";
        }

        if (preg_match('/columns=\{\[[\s\S]*?\bheader\s*:/', $content)) {
            $errors[] = "DataTable em {$path} usa a prop label na coluna — não header.";
        }

        if ($this->dataTablePassesRowsThroughDataProp($content)) {
            $errors[] = "DataTable em {$path} recebe as linhas pela prop rows (array) ou paginator (resposta paginada) — não data.";
        }

        if (preg_match('/<(?:SearchSelect)\b[\s\S]{0,800}?\{\s*label\s*:[\s\S]{0,120}\bvalue\s*:/', $content)) {
            $errors[] = "SearchSelect em {$path} usa options [{ id, name }] — não { value, label }.";
        }

        return $errors;
    }

    /**
     * O DataTable do ERP lê as linhas de `rows` ou `paginator`; `data` é ignorado e a lista fica vazia.
     */
    private function dataTablePassesRowsThroughDataProp(string $content): bool
    {
        if (! preg_match_all('/<DataTable\b/', $content, $matches, PREG_OFFSET_CAPTURE)) {
            return false;
        }

        foreach ($matches[0] as [, $offset]) {
            $tag = substr($content, $offset, 3000);
            $end = strpos($tag, '/>');
            $tag = $end === false ? $tag : substr($tag, 0, $end);

            if (preg_match('/\sdata=\{/', $tag)) {
                return true;
            }
        }

        return false;
    }
}
