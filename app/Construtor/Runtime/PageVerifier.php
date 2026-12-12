<?php

declare(strict_types=1);

namespace App\Construtor\Runtime;

use App\Construtor\Codegen\ApiPathValidator;
use App\Construtor\Codegen\CompileGate;
use App\Construtor\Codegen\GeneratedCodeSanitizer;
use App\Construtor\Codegen\GeneratedCodeValidator;
use App\Construtor\Codegen\GeneratedInsightQualityValidator;
use App\Construtor\Codegen\UrlAllowlistValidator;
use App\Construtor\Qa\PageQaRunner;

/**
 * Verificação genérica do rascunho: saneamento, segurança (imports, padrões proibidos, APIs e URLs
 * permitidas), compilação real (esbuild) e QA básico. Avisos de qualidade não bloqueiam.
 */
class PageVerifier
{
    public function __construct(
        private readonly GeneratedCodeSanitizer $sanitizer,
        private readonly GeneratedCodeValidator $codeValidator,
        private readonly ApiPathValidator $apiPathValidator,
        private readonly UrlAllowlistValidator $urlAllowlistValidator,
        private readonly GeneratedInsightQualityValidator $qualityValidator,
        private readonly CompileGate $compileGate,
        private readonly PageQaRunner $qaRunner,
    ) {}

    /**
     * Sanea o rascunho no lugar e devolve erros (bloqueiam) e avisos (sugestões).
     *
     * @return array{valid: bool, errors: list<string>, warnings: list<string>}
     */
    public function verify(AgentRun $run): array
    {
        $draft = $run->draft;

        if (! $draft->exists(PageDraft::ENTRY)) {
            return ['valid' => false, 'errors' => ['Page.tsx não existe. Crie o arquivo de entrada com export default.'], 'warnings' => []];
        }

        foreach ($this->sanitizer->sanitizeFiles($draft->files()) as $path => $content) {
            if ($content !== $draft->read($path)) {
                $draft->write($path, $content);
            }
        }

        $files = $draft->storedFiles();
        $errors = array_merge(
            $this->codeValidator->validate($files),
            $this->apiPathValidator->validate($files, $run->extTablesCreated()),
            $this->urlAllowlistValidator->validate($files),
        );

        if ($errors === []) {
            $compile = $this->compileGate->compile($files, $run->page->id);
            $errors = $compile['valid'] ? [] : $compile['errors'];
        }

        if ($errors === []) {
            $errors = $this->qaRunner->run($run->page, ['preview_loads'], $files)['errors'];
        }

        $result = [
            'valid' => $errors === [],
            'errors' => array_values(array_map(fn ($error) => $this->relativize((string) $error, $draft), $errors)),
            'warnings' => array_values(array_merge(
                array_map(fn ($warning) => $this->relativize((string) $warning, $draft), $this->qualityValidator->validate($files)),
                $this->accessibilityWarnings($draft),
            )),
        ];

        $run->recordCheck($result);

        return $result;
    }

    /**
     * Campos sem rótulo visível (TextInput/Select/SearchSelect sem label e sem InputLabel/FormField).
     *
     * @return list<string>
     */
    private function accessibilityWarnings(PageDraft $draft): array
    {
        $warnings = [];

        foreach ($draft->files() as $path => $content) {
            if (! preg_match('/\.(tsx|jsx)$/', $path)) {
                continue;
            }

            $lines = explode("\n", $content);

            foreach ($lines as $index => $line) {
                if (preg_match('/<(TextInput|CurrencyInput|MaskedInput|Select|SearchSelect)\b/', $line, $match) !== 1) {
                    continue;
                }

                $tag = $this->tagSource($lines, $index);

                if (preg_match('/\b(label|aria-label)=|type=["\']hidden/', $tag) === 1) {
                    continue;
                }

                $context = implode("\n", array_slice($lines, max(0, $index - 6), 7));

                if (preg_match('/InputLabel|FormField|<label/', $context) === 1) {
                    continue;
                }

                $warnings[] = "{$path}:".($index + 1)." — {$match[1]} sem rótulo visível. Use label=\"…\" (TextInput) ou envolva em <FormField label=\"…\">.";
            }
        }

        return array_slice($warnings, 0, 10);
    }

    /**
     * @param  list<string>  $lines
     */
    private function tagSource(array $lines, int $start): string
    {
        $tag = '';

        for ($index = $start; $index < min(count($lines), $start + 15); $index++) {
            $tag .= $lines[$index]."\n";

            if (str_contains($lines[$index], '/>') || preg_match('/>\s*$/', $lines[$index]) === 1) {
                break;
            }
        }

        return $tag;
    }

    private function relativize(string $message, PageDraft $draft): string
    {
        return str_replace('pages/'.$draft->pageId.'/', '', $message);
    }
}
