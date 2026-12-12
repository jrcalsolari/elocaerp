<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundWebhookOperationMode;
use App\Models\InboundWebhook;

/**
 * Uma ação do evento: destino, modo, ID externo e de/para.
 * É o destino principal (key "principal") ou uma ação condicional do webhook.
 */
final class InboundRoute
{
    /**
     * @param  array<string, mixed>  $mapping
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $targetKey,
        public readonly InboundWebhookOperationMode $operationMode,
        public readonly ?string $externalIdPath,
        public readonly array $mapping,
        public readonly bool $stopAfter = false,
    ) {}

    public const PRINCIPAL_KEY = 'principal';

    public static function principal(InboundWebhook $webhook): self
    {
        return new self(
            self::PRINCIPAL_KEY,
            'Destino principal',
            (string) $webhook->target_key,
            $webhook->operation_mode ?? InboundWebhookOperationMode::Upsert,
            filled($webhook->external_id_path) ? $webhook->external_id_path : null,
            (array) ($webhook->mapping ?? ['fields' => [], 'children' => []]),
        );
    }

    /**
     * @param  array<string, mixed>  $route
     */
    public static function fromArray(array $route): self
    {
        return new self(
            (string) $route['key'],
            (string) ($route['name'] ?? 'Rota'),
            (string) ($route['target_key'] ?? ''),
            InboundWebhookOperationMode::tryFrom((string) ($route['operation_mode'] ?? '')) ?? InboundWebhookOperationMode::Upsert,
            filled($route['external_id_path'] ?? null) ? (string) $route['external_id_path'] : null,
            (array) ($route['mapping'] ?? ['fields' => [], 'children' => []]),
            (bool) ($route['stop_after'] ?? false),
        );
    }

    public function isPrincipal(): bool
    {
        return $this->key === self::PRINCIPAL_KEY;
    }

    /**
     * @return array{key: string, name: string}
     */
    public function summary(): array
    {
        return ['key' => $this->key, 'name' => $this->name];
    }
}
