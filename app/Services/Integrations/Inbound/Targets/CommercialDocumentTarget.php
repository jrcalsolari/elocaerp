<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\EntityType;
use App\Models\CommercialDocument;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Documentos comerciais (venda, orçamento, locação, compra, OS) com itens: todos na tabela unificada
 * commercial_documents, gravados pelo serviço de domínio do tipo.
 */
class CommercialDocumentTarget extends AbstractInboundTarget
{
    /**
     * @param  class-string<FormRequest>  $storeRequest
     * @param  class-string<FormRequest>  $updateRequest
     * @param  Closure(array<string, mixed>): Model  $creator
     * @param  Closure(Model, array<string, mixed>): Model  $updater
     * @param  list<string>  $essential
     * @param  array<string, mixed>  $forced
     * @param  (Closure(array<string, mixed>, ?Model): array<string, mixed>)|null  $prepare  ajustes do tipo (ex.: depósito padrão da venda)
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $icon,
        private readonly string $description,
        private readonly EntityType $entityType,
        private readonly string $storeRequest,
        private readonly string $updateRequest,
        private readonly Closure $creator,
        private readonly Closure $updater,
        private readonly string $indexRoute,
        private readonly string $permission,
        private readonly array $essential = ['partner_id', 'issue_date', 'notes', 'discount'],
        private readonly array $forced = [],
        private readonly ?string $updateRouteParameter = null,
        private readonly ?string $storeRouteName = null,
        private readonly ?string $updateRouteName = null,
        private readonly ?Closure $prepare = null,
    ) {}

    public function preparePayload(array $payload, ?Model $existing): array
    {
        return $this->prepare !== null ? ($this->prepare)($payload, $existing) : $payload;
    }

    public function validationRouteName(bool $updating): ?string
    {
        return $updating ? $this->updateRouteName : $this->storeRouteName;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function icon(): string
    {
        return $this->icon;
    }

    public function group(): string
    {
        return 'Documentos';
    }

    public function description(): string
    {
        return $this->description;
    }

    public function modelClass(): string
    {
        return CommercialDocument::class;
    }

    public function table(): string
    {
        return 'commercial_documents';
    }

    public function children(): array
    {
        return [
            'items' => ['label' => 'Itens', 'table' => 'commercial_document_items'],
        ];
    }

    public function essentialFields(): array
    {
        return $this->essential;
    }

    public function hiddenFields(): array
    {
        return [
            ...parent::hiddenFields(),
            'generate_first_invoice',
            'generate_contract',
            'request_signature',
            'create_separation',
            'requires_approval',
            'pdv_session_id',
            'presencial_sale',
            'usage_partner_address_id',
            'delivery_partner_address_id',
            'return_partner_address_id',
        ];
    }

    public function forcedValues(): array
    {
        return $this->forced;
    }

    public function storeRequest(): string
    {
        return $this->storeRequest;
    }

    public function updateRequest(): string
    {
        return $this->updateRequest;
    }

    public function updateRouteParameter(): ?string
    {
        return $this->updateRouteParameter;
    }

    public function create(array $data): Model
    {
        return ($this->creator)($data);
    }

    public function update(Model $record, array $data): Model
    {
        return ($this->updater)($record, $data);
    }

    protected function statusEntityType(): ?EntityType
    {
        return $this->entityType;
    }

    public function indexRoute(): ?string
    {
        return $this->indexRoute;
    }

    public function permission(): string
    {
        return $this->permission;
    }
}
