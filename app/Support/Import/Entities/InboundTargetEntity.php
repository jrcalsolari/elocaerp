<?php

declare(strict_types=1);

namespace App\Support\Import\Entities;

use App\Ai\Runtime\FormRequestRunner;
use App\Enums\EntityType;
use App\Services\Integrations\Inbound\Targets\InboundTarget;
use App\Support\Validation\FormRequestIntrospector;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cadastro importável a partir de um destino de webhook de entrada (parceiros, produtos, serviços, títulos):
 * mesmos FormRequests, mesmos services e mesmas regras de preparo do payload.
 */
final class InboundTargetEntity extends AbstractImportableEntity
{
    /**
     * @param  Closure(Builder<Model>): mixed|null  $scope
     */
    public function __construct(
        private readonly InboundTarget $target,
        private readonly string $key,
        private readonly string $label,
        private readonly string $singular,
        private readonly ?string $updatePermission,
        private readonly ?Closure $scope = null,
        private readonly ?EntityType $statusEntity = null,
        private readonly ?string $customFieldEntity = null,
        private readonly string $displayColumn = 'name',
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function singular(): string
    {
        return $this->singular;
    }

    public function modelClass(): string
    {
        return $this->target->modelClass();
    }

    public function table(): string
    {
        return $this->target->table();
    }

    public function createPermission(): ?string
    {
        return $this->target->permission();
    }

    public function updatePermission(): ?string
    {
        return $this->updatePermission;
    }

    public function query(): Builder
    {
        $query = ($this->target->modelClass())::query();

        if ($this->scope !== null) {
            ($this->scope)($query);
        }

        return $query;
    }

    public function displayColumn(): string
    {
        return $this->displayColumn;
    }

    public function hiddenFields(): array
    {
        return $this->target->hiddenFields();
    }

    public function essentialFields(): array
    {
        return $this->target->essentialFields();
    }

    public function inferredFields(): array
    {
        return $this->target->inferredFields();
    }

    public function defaults(): array
    {
        return $this->target->defaults();
    }

    public function forcedValues(): array
    {
        return $this->target->forcedValues();
    }

    public function rules(): array
    {
        return FormRequestIntrospector::rules($this->target->storeRequest(), $this->target->validationRouteName(false));
    }

    public function attributeLabels(): array
    {
        return FormRequestIntrospector::attributes($this->target->storeRequest(), $this->target->validationRouteName(false));
    }

    public function validate(array $payload, ?Model $existing): array
    {
        $updating = $existing !== null;

        return app(FormRequestRunner::class)->validate(
            $updating ? $this->target->updateRequest() : $this->target->storeRequest(),
            $payload,
            $updating ? $this->target->updateRouteParameter() : null,
            $existing,
            $this->target->validationRouteName($updating),
        );
    }

    public function preparePayload(array $payload, ?Model $existing): array
    {
        return $this->target->preparePayload($payload, $existing);
    }

    public function create(array $data): Model
    {
        return $this->target->create($data);
    }

    public function update(Model $record, array $data): Model
    {
        return $this->target->update($record, $data);
    }

    public function lockReason(Model $record): ?string
    {
        return $this->target->lockReason($record);
    }

    public function statusEntity(): ?EntityType
    {
        return $this->statusEntity;
    }

    public function customFieldEntity(): ?string
    {
        return $this->customFieldEntity;
    }
}
