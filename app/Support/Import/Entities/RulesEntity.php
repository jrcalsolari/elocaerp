<?php

declare(strict_types=1);

namespace App\Support\Import\Entities;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * Cadastro simples cuja tela valida inline no controller (ex.: lookups): regras e gravação declaradas aqui,
 * espelhando o controller da tela.
 */
final class RulesEntity extends AbstractImportableEntity
{
    /**
     * @param  class-string<Model>  $model
     * @param  Closure(?Model): array<string, mixed>  $rules
     * @param  array<string, string>  $attributes
     * @param  (Closure(array<string, mixed>): Model)|null  $creator
     * @param  (Closure(Model, array<string, mixed>): Model)|null  $updater
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $singular,
        private readonly string $model,
        private readonly ?string $createPermission,
        private readonly ?string $updatePermission,
        private readonly Closure $rules,
        private readonly array $attributes = [],
        private readonly ?Closure $creator = null,
        private readonly ?Closure $updater = null,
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
        return $this->model;
    }

    public function createPermission(): ?string
    {
        return $this->createPermission;
    }

    public function updatePermission(): ?string
    {
        return $this->updatePermission;
    }

    public function query(): Builder
    {
        return ($this->model)::query();
    }

    public function displayColumn(): string
    {
        return $this->displayColumn;
    }

    public function rules(): array
    {
        return ($this->rules)(null);
    }

    public function attributeLabels(): array
    {
        return $this->attributes;
    }

    public function validate(array $payload, ?Model $existing): array
    {
        $validator = Validator::make($payload, ($this->rules)($existing), [], $this->attributes);

        return $validator->fails()
            ? ['valid' => false, 'data' => [], 'errors' => $validator->errors()->toArray()]
            : ['valid' => true, 'data' => $validator->validated(), 'errors' => []];
    }

    public function create(array $data): Model
    {
        return $this->creator !== null ? ($this->creator)($data) : ($this->model)::query()->create($data);
    }

    public function update(Model $record, array $data): Model
    {
        if ($this->updater !== null) {
            return ($this->updater)($record, $data);
        }

        $record->update($data);

        return $record;
    }
}
