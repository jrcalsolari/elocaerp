<?php

declare(strict_types=1);

namespace App\Support\Automation;

final class CatalogAgentFactResult
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $requiredIdentifiers
     */
    public function __construct(
        public readonly int $count,
        public readonly array $rows,
        public readonly string $summaryText,
        public readonly array $requiredIdentifiers,
    ) {}

    /**
     * @return array{count: int, rows: list<array<string, mixed>>, summary_text: string, required_identifiers: list<string>}
     */
    public function toArray(): array
    {
        return [
            'count' => $this->count,
            'rows' => $this->rows,
            'summary_text' => $this->summaryText,
            'required_identifiers' => $this->requiredIdentifiers,
        ];
    }

    public function toPromptBlock(): string
    {
        $payload = json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return "Use estes fatos como fonte da verdade. Cite cada identificador listado quando count > 0.\n{$payload}";
    }
}
