<?php

declare(strict_types=1);

namespace App\Support\Import\Readers;

use App\Support\Import\ImportFileException;
use Generator;
use JsonException;

/**
 * JSON como tabela: aceita uma lista de objetos ou um objeto que embrulha a lista (ex.: {"data": [...]}).
 * Objetos aninhados viram colunas com caminho ("endereco.cidade"); listas de valores viram texto separado por vírgula.
 */
final class JsonReader implements TabularReader
{
    private const PREFERRED_WRAPPERS = ['data', 'items', 'records', 'rows', 'results', 'registros', 'itens', 'dados'];

    /** @var list<string> */
    private array $header = [];

    /** @var list<array<string, string>> */
    private array $records = [];

    public function __construct(string $path)
    {
        $maxBytes = (int) config('import.max_json_bytes', 20 * 1024 * 1024);
        $size = (int) @filesize($path);

        if ($size > $maxBytes) {
            throw new ImportFileException('Arquivo JSON grande demais (máximo '.intdiv($maxBytes, 1024 * 1024).' MB). Para volumes maiores use Excel ou CSV.');
        }

        $raw = (string) @file_get_contents($path);
        $raw = str_starts_with($raw, "\xEF\xBB\xBF") ? substr($raw, 3) : $raw;

        try {
            $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException $exception) {
            throw new ImportFileException('JSON inválido: '.$exception->getMessage().'.');
        }

        $list = $this->recordList($decoded);
        $columns = [];

        foreach ($list as $item) {
            $flat = is_array($item) ? $this->flatten($item) : ['valor' => $this->scalar($item)];
            $this->records[] = $flat;

            foreach (array_keys($flat) as $column) {
                $columns[$column] = true;
            }
        }

        $this->header = array_map('strval', array_keys($columns));
    }

    public function sheets(): array
    {
        return ['Registros'];
    }

    public function rows(?string $sheet = null): Generator
    {
        yield 1 => $this->header;

        foreach ($this->records as $index => $record) {
            yield $index + 2 => array_map(fn (string $column) => $record[$column] ?? '', $this->header);
        }
    }

    /**
     * @return list<mixed>
     */
    private function recordList(mixed $decoded): array
    {
        if (! is_array($decoded)) {
            throw new ImportFileException('O JSON precisa ser uma lista de registros ou um objeto que contenha essa lista.');
        }

        if (array_is_list($decoded)) {
            return $decoded;
        }

        $lists = array_filter($decoded, fn ($value) => is_array($value) && array_is_list($value) && $value !== [] && is_array($value[0]));

        foreach (self::PREFERRED_WRAPPERS as $wrapper) {
            if (isset($lists[$wrapper])) {
                return $lists[$wrapper];
            }
        }

        if (count($lists) === 1) {
            return reset($lists);
        }

        return [$decoded];
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return array<string, string>
     */
    private function flatten(array $item, string $prefix = ''): array
    {
        $flat = [];

        foreach ($item as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value) && ! array_is_list($value)) {
                $flat += $this->flatten($value, $path);

                continue;
            }

            if (is_array($value)) {
                $scalars = array_filter($value, fn ($entry) => ! is_array($entry));
                $flat[$path] = count($scalars) === count($value)
                    ? implode(', ', array_map(fn ($entry) => $this->scalar($entry), $value))
                    : (string) json_encode($value, JSON_UNESCAPED_UNICODE);

                continue;
            }

            $flat[$path] = $this->scalar($value);
        }

        return $flat;
    }

    private function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value === true => 'true',
            $value === false => 'false',
            is_float($value) => rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
            default => (string) $value,
        };
    }
}
