<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Enums\EntityType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Um cadastro que aceita importação. Tudo reaproveita o que a tela já usa: as mesmas regras de
 * validação (FormRequest), o mesmo service para gravar e o mesmo bloqueio por situação.
 */
interface ImportableEntity
{
    /** Chave da tela (a mesma do registro de exportação, ex.: "partners.client", "warehouses"). */
    public function key(): string;

    /** Nome no plural, para títulos ("Clientes"). */
    public function label(): string;

    /** Nome no singular, para mensagens ("cliente"). */
    public function singular(): string;

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string;

    public function table(): string;

    public function createPermission(): ?string;

    public function updatePermission(): ?string;

    /**
     * Recorte de registros desta tela (ex.: só produtos, não serviços), usado para achar existentes.
     *
     * @return Builder<Model>
     */
    public function query(): Builder;

    /** Coluna que identifica o registro por nome (busca de FK e mensagens). */
    public function displayColumn(): string;

    /**
     * Campos que nunca aparecem no de/para (papéis, flags e controles internos da tela).
     *
     * @return list<string>
     */
    public function hiddenFields(): array;

    /**
     * Campos sugeridos primeiro no de/para.
     *
     * @return list<string>
     */
    public function essentialFields(): array;

    /**
     * Campos que a tela deduz sozinha quando não vêm (ex.: tipo de pessoa pelo documento).
     *
     * @return list<string>
     */
    public function inferredFields(): array;

    /**
     * Valores aplicados a novos registros quando o arquivo não traz o campo.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * Valores sempre aplicados (ex.: flag do papel do parceiro).
     *
     * @return array<string, mixed>
     */
    public function forcedValues(): array;

    /**
     * Regras de validação da inclusão (descrevem os campos do de/para).
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Rótulos dos campos declarados pela tela.
     *
     * @return array<string, string>
     */
    public function attributeLabels(): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function validate(array $payload, ?Model $existing): array;

    /**
     * Ajustes da tela antes de validar (ex.: tipo de pessoa pelo documento).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function preparePayload(array $payload, ?Model $existing): array;

    /**
     * @param  array<string, mixed>  $data  dados validados
     */
    public function create(array $data): Model;

    /**
     * @param  array<string, mixed>  $data  dados validados
     */
    public function update(Model $record, array $data): Model;

    /** Motivo de bloqueio de alteração (ex.: situação que não permite editar), ou null. */
    public function lockReason(Model $record): ?string;

    /** Catálogo de situações (status_definitions) da coluna status, quando houver. */
    public function statusEntity(): ?EntityType;

    /** Entidade dos campos personalizados (custom_field_definitions.entity_type), quando houver. */
    public function customFieldEntity(): ?string;
}
