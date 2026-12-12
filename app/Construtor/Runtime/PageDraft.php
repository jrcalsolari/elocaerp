<?php

declare(strict_types=1);

namespace App\Construtor\Runtime;

use InvalidArgumentException;

/**
 * Cópia de trabalho dos arquivos de uma página durante um turno do agente.
 *
 * O agente lê e edita por caminhos relativos à página (ex.: `Page.tsx`, `components/Kpis.tsx`);
 * o armazenamento usa `pages/{pageId}/...`. Nada vai para o banco até o runner promover o rascunho.
 */
final class PageDraft
{
    public const ENTRY = 'Page.tsx';

    private const ALLOWED_EXTENSIONS = ['tsx', 'ts', 'jsx', 'js', 'json', 'css'];

    private const MAX_FILES = 40;

    private const MAX_FILE_BYTES = 200_000;

    /** @var array<string, string> relativo → conteúdo */
    private array $files = [];

    /** @var array<string, string> */
    private array $original;

    /**
     * @param  array<string, string>  $storedFiles  caminho armazenado (pages/{id}/...) → conteúdo
     */
    public function __construct(
        public readonly string $pageId,
        array $storedFiles = [],
    ) {
        foreach ($storedFiles as $path => $content) {
            $this->files[$this->relative($path)] = $content;
        }

        ksort($this->files);
        $this->original = $this->files;
    }

    /**
     * @return array<string, int> caminho relativo → nº de linhas
     */
    public function listing(): array
    {
        return array_map(fn (string $content) => substr_count($content, "\n") + 1, $this->files);
    }

    public function exists(string $path): bool
    {
        return array_key_exists($this->normalize($path), $this->files);
    }

    public function read(string $path): string
    {
        $path = $this->normalize($path);

        if (! array_key_exists($path, $this->files)) {
            throw new InvalidArgumentException("Arquivo {$path} não existe. Arquivos: ".implode(', ', array_keys($this->files) ?: ['(nenhum)']).'.');
        }

        return $this->files[$path];
    }

    public function write(string $path, string $content): void
    {
        $path = $this->normalize($path);

        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException("Arquivo {$path} grande demais. Divida em componentes menores.");
        }

        if (! array_key_exists($path, $this->files) && count($this->files) >= self::MAX_FILES) {
            throw new InvalidArgumentException('Limite de '.self::MAX_FILES.' arquivos por tela.');
        }

        $this->files[$path] = str_replace("\r\n", "\n", $content);
        ksort($this->files);
    }

    /**
     * Troca as linhas first..last (1-based, inclusivas) por $replace, conferindo que o trecho atual
     * corresponde a $search (ignorando espaços nas pontas de cada linha).
     */
    public function replaceLines(string $path, string $search, int $firstLine, int $lastLine, string $replace): void
    {
        $content = $this->read($path);
        $lines = explode("\n", $content);
        $total = count($lines);

        if ($firstLine < 1 || $lastLine < $firstLine || $lastLine > $total) {
            throw new InvalidArgumentException("Intervalo de linhas inválido ({$firstLine}-{$lastLine}); o arquivo tem {$total} linhas.");
        }

        $current = array_slice($lines, $firstLine - 1, $lastLine - $firstLine + 1);

        if ($this->comparable(implode("\n", $current)) !== $this->comparable($search)) {
            $located = $this->locate($lines, $search);

            if ($located === null) {
                throw new InvalidArgumentException(
                    "O trecho em search não corresponde às linhas {$firstLine}-{$lastLine} de {$path}. Releia o arquivo com ViewFileTool. Conteúdo atual dessas linhas:\n"
                    .implode("\n", $current)
                );
            }

            [$firstLine, $lastLine] = $located;
        }

        array_splice($lines, $firstLine - 1, $lastLine - $firstLine + 1, explode("\n", str_replace("\r\n", "\n", $replace)));
        $this->write($path, implode("\n", $lines));
    }

    public function delete(string $path): void
    {
        $path = $this->normalize($path);

        if ($path === self::ENTRY) {
            throw new InvalidArgumentException('Page.tsx é o arquivo de entrada e não pode ser apagado.');
        }

        unset($this->files[$path]);
    }

    public function isDirty(): bool
    {
        return $this->files !== $this->original;
    }

    /**
     * @return list<string>
     */
    public function changedPaths(): array
    {
        $paths = array_unique(array_merge(array_keys($this->files), array_keys($this->original)));

        return array_values(array_filter(
            $paths,
            fn (string $path) => ($this->files[$path] ?? null) !== ($this->original[$path] ?? null),
        ));
    }

    /**
     * @return array<string, string> caminho armazenado → conteúdo
     */
    public function storedFiles(): array
    {
        $stored = [];

        foreach ($this->files as $path => $content) {
            $stored[$this->stored($path)] = $content;
        }

        return $stored;
    }

    /**
     * @return array<string, string> caminho relativo → conteúdo
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * Resumo do diff por arquivo, para o histórico e para o chat.
     *
     * @return list<array{path: string, status: string, added: int, removed: int}>
     */
    public function diffSummary(): array
    {
        $summary = [];

        foreach ($this->changedPaths() as $path) {
            $before = isset($this->original[$path]) ? explode("\n", $this->original[$path]) : [];
            $after = isset($this->files[$path]) ? explode("\n", $this->files[$path]) : [];

            [$added, $removed] = self::lineDelta($before, $after);

            $summary[] = [
                'path' => $path,
                'status' => $before === [] ? 'added' : ($after === [] ? 'deleted' : 'modified'),
                'added' => $added,
                'removed' => $removed,
            ];
        }

        return $summary;
    }

    /**
     * Linhas adicionadas/removidas (LCS sobre o trecho que mudou; linhas repetidas contam).
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return array{0: int, 1: int}
     */
    public static function lineDelta(array $before, array $after): array
    {
        $start = 0;
        $beforeEnd = count($before);
        $afterEnd = count($after);

        while ($start < $beforeEnd && $start < $afterEnd && $before[$start] === $after[$start]) {
            $start++;
        }

        while ($beforeEnd > $start && $afterEnd > $start && $before[$beforeEnd - 1] === $after[$afterEnd - 1]) {
            $beforeEnd--;
            $afterEnd--;
        }

        $old = array_slice($before, $start, $beforeEnd - $start);
        $new = array_slice($after, $start, $afterEnd - $start);

        if ($old === [] || $new === []) {
            return [count($new), count($old)];
        }

        if (count($old) * count($new) > 4_000_000) {
            return [count(array_diff($new, $old)), count(array_diff($old, $new))];
        }

        $previous = array_fill(0, count($new) + 1, 0);

        foreach ($old as $oldLine) {
            $current = [0];

            foreach ($new as $index => $newLine) {
                $current[] = $oldLine === $newLine ? $previous[$index] + 1 : max($previous[$index + 1], $current[$index]);
            }

            $previous = $current;
        }

        $common = $previous[count($new)];

        return [count($new) - $common, count($old) - $common];
    }

    public function stored(string $relative): string
    {
        return 'pages/'.$this->pageId.'/'.$this->normalize($relative);
    }

    private function relative(string $stored): string
    {
        $prefix = 'pages/'.$this->pageId.'/';

        return $this->normalize(str_starts_with($stored, $prefix) ? substr($stored, strlen($prefix)) : basename($stored));
    }

    private function normalize(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        $prefix = 'pages/'.$this->pageId.'/';

        if (str_starts_with($path, $prefix)) {
            $path = substr($path, strlen($prefix));
        }

        $path = ltrim(preg_replace('#^\./#', '', $path) ?? $path, '/');

        if ($path === '' || str_contains($path, '..') || preg_match('#^[A-Za-z0-9_\-./]+$#', $path) !== 1) {
            throw new InvalidArgumentException("Caminho inválido: \"{$path}\". Use caminhos relativos à tela, ex.: Page.tsx ou components/Resumo.tsx.");
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Extensão não permitida: .'.$extension.'. Use '.implode(', ', self::ALLOWED_EXTENSIONS).'.');
        }

        return $path;
    }

    private function comparable(string $text): string
    {
        $lines = array_map('trim', explode("\n", str_replace("\r\n", "\n", trim($text))));

        return implode("\n", array_values(array_filter($lines, fn (string $line) => $line !== '')));
    }

    /**
     * Procura o trecho no arquivo quando o agente errou o número das linhas.
     *
     * @param  list<string>  $lines
     * @return array{0: int, 1: int}|null
     */
    private function locate(array $lines, string $search): ?array
    {
        $needle = $this->comparable($search);

        if ($needle === '') {
            return null;
        }

        $size = count(explode("\n", trim(str_replace("\r\n", "\n", $search))));
        $matches = [];

        for ($start = 0; $start + $size <= count($lines); $start++) {
            if ($this->comparable(implode("\n", array_slice($lines, $start, $size))) === $needle) {
                $matches[] = [$start + 1, $start + $size];
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }
}
