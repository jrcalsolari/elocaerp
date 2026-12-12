<?php

namespace App\Services\Integrations\Inbound;

/**
 * Resultado de aplicar o de/para: dados para o serviço, erros por campo e rastro (origem → valor) para a prévia.
 */
final class InboundMappingResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<string>>  $errors
     * @param  array<string, array{source: ?string, raw: mixed, value: mixed}>  $trace
     */
    public function __construct(
        public array $data = [],
        public array $errors = [],
        public array $trace = [],
    ) {}

    public function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
