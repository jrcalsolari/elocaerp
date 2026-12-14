<?php

namespace App\Ai\Support\ScreenActions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Uma ação da tela descoberta a partir da rota (método, registro vinculado, FormRequest e permissão).
 * Nada aqui é escrito à mão por tela: tudo vem do roteamento e do controller.
 */
final class ScreenAction
{
    /**
     * @param  class-string<Model>|null  $recordModel
     * @param  class-string<FormRequest>|null  $formRequest
     */
    public function __construct(
        public readonly string $routeName,
        public readonly string $method,
        public readonly ?string $recordParameter,
        public readonly ?string $recordModel,
        public readonly ?string $formRequest,
        public readonly bool $acceptsPayload,
        public readonly ?string $permission,
        public readonly bool $irreversible,
    ) {}

    public function requiresRecord(): bool
    {
        return $this->recordParameter !== null;
    }

    /**
     * Payload declarado em FormRequest (schema conhecido) ou lido livremente pelo controller.
     */
    public function payloadKind(): string
    {
        return match (true) {
            $this->formRequest !== null => 'declared',
            $this->acceptsPayload => 'undeclared',
            default => 'none',
        };
    }

    /**
     * @return array{action: string, method: string, requires_record: bool, record_type: string|null, payload: string, irreversible: bool}
     */
    public function summary(): array
    {
        return [
            'action' => $this->routeName,
            'method' => $this->method,
            'requires_record' => $this->requiresRecord(),
            'record_type' => $this->recordModel !== null ? class_basename($this->recordModel) : null,
            'payload' => $this->payloadKind(),
            'irreversible' => $this->irreversible,
        ];
    }
}
