<?php

namespace App\Ai\Support\ScreenActions;

use Illuminate\Database\Eloquent\Model;

/**
 * Resultado de validar ou executar uma ação de tela, já traduzido para o agente e para o usuário.
 */
final class ScreenActionOutcome
{
    /**
     * @param  list<string>  $errors
     * @param  array<string, list<string>>  $fieldErrors
     */
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $message = null,
        public readonly array $errors = [],
        public readonly array $fieldErrors = [],
        public readonly ?Model $record = null,
        public readonly ?string $resultRecordId = null,
    ) {}

    /**
     * @param  array<string, list<string>>  $fieldErrors
     */
    public static function failure(string $message, array $fieldErrors = []): self
    {
        $errors = collect($fieldErrors)->flatten()->filter(fn ($value) => is_string($value))->unique()->values()->all();

        return new self(false, $message, $errors !== [] ? $errors : [$message], $fieldErrors);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'success' => $this->ok,
            'message' => $this->message,
            'errors' => $this->ok ? null : $this->errors,
            'field_errors' => $this->fieldErrors !== [] ? $this->fieldErrors : null,
            'record_id' => $this->resultRecordId,
        ], fn ($value) => $value !== null);
    }
}
