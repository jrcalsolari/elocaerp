<?php

namespace App\Construtor\Catalog;

class OperationDefinition
{
    /**
     * @param  list<string>  $filters
     * @param  array<string, string>  $responseFields
     * @param  array<string, string|array<string, mixed>>  $params
     */
    public function __construct(
        public readonly string $operation,
        public readonly string $description,
        public readonly string $kind,
        public readonly ?string $handler,
        public readonly string $permission,
        public readonly array $filters,
        public readonly array $responseFields,
        public readonly array $params = [],
        public readonly bool $requiresConfirmation = false,
        public readonly ?string $connectionId = null,
        public readonly ?string $method = null,
        public readonly ?string $path = null,
    ) {}

    /**
     * @param  list<string>  $filters
     * @param  array<string, string>  $responseFields
     */
    public static function query(
        string $operation,
        string $description,
        string $handler,
        string $permission,
        array $filters,
        array $responseFields,
    ): self {
        return new self(
            operation: $operation,
            description: $description,
            kind: 'query',
            handler: $handler,
            permission: $permission,
            filters: $filters,
            responseFields: $responseFields,
        );
    }

    /**
     * @param  list<string>  $filters
     * @param  array<string, string>  $responseFields
     * @param  array<string, string|array<string, mixed>>  $params
     */
    public static function action(
        string $operation,
        string $description,
        string $handler,
        string $permission,
        array $filters = [],
        array $responseFields = [],
        array $params = [],
        bool $requiresConfirmation = false,
    ): self {
        return new self(
            operation: $operation,
            description: $description,
            kind: 'action',
            handler: $handler,
            permission: $permission,
            filters: $filters,
            responseFields: $responseFields,
            params: $params,
            requiresConfirmation: $requiresConfirmation,
        );
    }

    /**
     * @param  list<string>  $filters
     * @param  array<string, string>  $responseFields
     */
    public static function external(
        string $operation,
        string $connectionId,
        string $name,
        string $description,
        string $method,
        string $path,
        string $permission,
        array $filters,
        array $responseFields,
        bool $requiresConfirmation = false,
    ): self {
        return new self(
            operation: $operation,
            description: $description,
            kind: 'query',
            handler: null,
            permission: $permission,
            filters: $filters,
            responseFields: $responseFields,
            requiresConfirmation: $requiresConfirmation,
            connectionId: $connectionId,
            method: $method,
            path: $path,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toAiContext(): array
    {
        return [
            'operation' => $this->operation,
            'description' => $this->description,
            'kind' => $this->kind,
            'permission' => $this->permission,
            'filters' => $this->filters,
            'params' => $this->params,
            'response' => $this->responseFields,
            'requiresConfirmation' => $this->requiresConfirmation,
        ];
    }
}
