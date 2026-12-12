<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * Resultado de uma simulação ou importação.
 */
final class ImportOutcome
{
    public int $processed = 0;

    public int $created = 0;

    public int $updated = 0;

    public int $errorCount = 0;

    public bool $committed = false;

    public bool $aborted = false;

    /** @var list<array{row: int, column: string, field: string, value: string, message: string}> */
    public array $errors = [];

    /** @var list<array<string, mixed>> */
    public array $unresolved = [];

    public function __construct(
        private readonly int $maxStoredErrors,
        private readonly int $abortAfterErrors,
    ) {}

    public function addError(int $row, string $column, string $field, string $value, string $message): void
    {
        $this->errorCount++;

        if (count($this->errors) < $this->maxStoredErrors) {
            $this->errors[] = [
                'row' => $row,
                'column' => $column,
                'field' => $field,
                'value' => mb_substr($value, 0, 200),
                'message' => $message,
            ];
        }
    }

    public function hasErrors(): bool
    {
        return $this->errorCount > 0;
    }

    public function shouldAbort(): bool
    {
        if ($this->errorCount >= $this->abortAfterErrors) {
            $this->aborted = true;
        }

        return $this->aborted;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'processed' => $this->processed,
            'created' => $this->created,
            'updated' => $this->updated,
            'errors' => $this->errorCount,
            'aborted' => $this->aborted,
            'committed' => $this->committed,
            'related' => array_values(array_filter(array_map(fn (array $item) => $item['created'] > 0 ? [
                'field' => $item['field'],
                'entity_label' => $item['entity_label'],
                'count' => $item['created'],
            ] : null, $this->unresolved))),
            'unresolved' => $this->unresolved,
        ];
    }
}
