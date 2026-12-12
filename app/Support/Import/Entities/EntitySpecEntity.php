<?php

declare(strict_types=1);

namespace App\Support\Import\Entities;

use App\Ai\Catalog\Entities\EntityAgentSpec;
use App\Ai\Runtime\FormRequestRunner;
use App\Enums\EntityType;
use App\Support\Validation\FormRequestIntrospector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Cadastro importável descrito pela spec do copiloto de tela: model, permissões, FormRequests,
 * gravação pela regra da tela ({@see EntityAgentSpec::createRecord()}) e recorte fixo.
 */
final class EntitySpecEntity extends AbstractImportableEntity
{
    public function __construct(
        private readonly EntityAgentSpec $spec,
        private readonly ?string $title = null,
    ) {}

    public function key(): string
    {
        return $this->spec->key;
    }

    public function label(): string
    {
        return $this->title ?? Str::ucfirst($this->spec->label);
    }

    public function singular(): string
    {
        return $this->spec->entityLabel;
    }

    public function modelClass(): string
    {
        return $this->spec->model;
    }

    public function createPermission(): ?string
    {
        return $this->spec->permissions['create'] ?? null;
    }

    public function updatePermission(): ?string
    {
        return $this->spec->permissions['update'] ?? null;
    }

    public function query(): Builder
    {
        $query = ($this->spec->model)::query();

        if ($this->spec->scope !== null) {
            ($this->spec->scope)($query);
        }

        return $query;
    }

    public function displayColumn(): string
    {
        return $this->spec->displayColumn;
    }

    public function essentialFields(): array
    {
        return array_keys($this->spec->fields);
    }

    public function rules(): array
    {
        return $this->spec->storeRequest !== null
            ? FormRequestIntrospector::rules($this->spec->storeRequest, $this->routeName(false))
            : [];
    }

    public function attributeLabels(): array
    {
        $labels = $this->spec->storeRequest !== null
            ? FormRequestIntrospector::attributes($this->spec->storeRequest, $this->routeName(false))
            : [];

        foreach (array_keys($this->spec->fields) as $field) {
            $labels[$field] ??= $this->spec->fieldLabel($field);
        }

        return $labels;
    }

    public function validate(array $payload, ?Model $existing): array
    {
        $updating = $existing !== null;
        $request = $updating ? ($this->spec->updateRequest ?? $this->spec->storeRequest) : $this->spec->storeRequest;

        if ($request === null) {
            return ['valid' => false, 'data' => [], 'errors' => ['_' => ['Esta tela não aceita '.($updating ? 'alteração' : 'inclusão').' por importação.']]];
        }

        return app(FormRequestRunner::class)->validate(
            $request,
            $payload,
            $updating ? $this->spec->routeParameter : null,
            $existing,
            $this->routeName($updating),
        );
    }

    public function create(array $data): Model
    {
        return $this->spec->createRecord($data);
    }

    public function update(Model $record, array $data): Model
    {
        return $this->spec->updateRecord($record, $data);
    }

    public function statusEntity(): ?EntityType
    {
        return $this->spec->statusEntity;
    }

    private function routeName(bool $updating): string
    {
        return Str::replaceLast('.index', $updating ? '.update' : '.store', $this->spec->route);
    }
}
