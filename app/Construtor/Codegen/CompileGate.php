<?php

namespace App\Construtor\Codegen;

use App\Support\Runtime\LambdaRuntime;

class CompileGate
{
    public function __construct(
        private readonly ConstrutorCompileClient $compiler,
    ) {}

    /**
     * @param  array<string, string>  $files
     * @return array{valid: bool, errors: list<string>}
     */
    public function compile(array $files, string $pageId): array
    {
        if ($files === []) {
            return ['valid' => false, 'errors' => ['Nenhum arquivo para compilar.']];
        }

        /**
         * No Lambda o Node não existe na função PHP: o ConstrutorCompileClient delega o esbuild à função
         * construtorCompile (CONSTRUTOR_COMPILE_FUNCTION). Só recusa quando essa função não está configurada.
         */
        $lambda = LambdaRuntime::isLambda();

        if ($lambda && ! LambdaRuntime::hasCompileFunction()) {
            return ['valid' => false, 'errors' => [LambdaRuntime::compilationUnavailableMessage()]];
        }

        if (! config('construtor.compile_in_tests', true)) {
            return $this->basicSyntaxCheck($files);
        }

        if (! $lambda && ! file_exists(base_path('scripts/construtor-preview-bundle.mjs'))) {
            return $this->basicSyntaxCheck($files);
        }

        $entry = $this->resolveEntryName($files);

        if ($entry === null) {
            return ['valid' => false, 'errors' => ['Arquivo de entrada Page.tsx não encontrado.']];
        }

        $result = $this->compiler->bundle($files, $entry);

        return [
            'valid' => $result['success'],
            'errors' => $result['errors'],
        ];
    }

    /**
     * @param  array<string, string>  $files
     * @return array{valid: bool, errors: list<string>}
     */
    private function basicSyntaxCheck(array $files): array
    {
        foreach ($files as $path => $content) {
            if (! str_contains($path, 'Page.')) {
                continue;
            }

            if (! str_contains($content, 'export default')) {
                return ['valid' => false, 'errors' => ["{$path} deve exportar componente default."]];
            }
        }

        return ['valid' => true, 'errors' => []];
    }

    /**
     * @param  array<string, string>  $files
     */
    private function resolveEntryName(array $files): ?string
    {
        foreach (array_keys($files) as $path) {
            if (str_ends_with($path, 'Page.tsx') || str_ends_with($path, 'Page.jsx')) {
                return basename($path);
            }
        }

        return null;
    }

    private function stripTypes(string $content): string
    {
        return $content;
    }
}
