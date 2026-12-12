<?php

namespace App\Ai\Catalog\Entities;

use App\Ai\Support\AiAssistantContext;
use App\Enums\EntityType;
use App\Services\Tql\SimpleFieldQlService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Laravel\Ai\Contracts\Tool;

/**
 * Descrição declarativa de uma entidade para o copiloto de tela genérico.
 *
 * Tudo que o agente faz sai daqui e reaproveita o que a tela já usa: os mesmos filtros/TQL da listagem,
 * o mesmo FormRequest para validar e a mesma exclusão protegida. Assim agente e tela nunca divergem.
 */
final class EntityAgentSpec
{
    /**
     * @param  class-string<Model>  $model
     * @param  array{view: string, create?: string|null, update?: string|null, delete?: string|null}  $permissions
     * @param  array<string, string>  $fields  campo => descrição curta (o que o agente pode preencher)
     * @param  list<string>  $searchColumns  colunas da busca livre (iguais às da tela)
     * @param  list<string>  $listColumns  colunas devolvidas nas consultas
     * @param  Closure(): array<string, array<string, mixed>>  $tqlFields  definição TQL da listagem
     * @param  class-string<FormRequest>|null  $storeRequest
     * @param  class-string<FormRequest>|null  $updateRequest
     * @param  array<string, array{model: class-string<Model>, search: list<string>, label: string, display?: string, scope?: Closure(Builder): mixed}>  $relations  colunas "relacao.coluna" buscam pela relação (ex.: partner.name)
     * @param  list<string>  $rules  regras de negócio em texto curto para o prompt
     * @param  list<string>  $with  relações carregadas nas consultas
     * @param  Closure(Builder): void|null  $scope  recorte fixo aplicado às consultas
     * @param  bool  $listFilter  a tela aceita filtro TQL aplicado pelo assistente
     * @param  Closure(Builder, string): mixed|null  $searchUsing  busca livre própria da tela (substitui $searchColumns)
     * @param  Closure(array<string, mixed>): Model|null  $creator  gravação da tela (service, regras) no lugar de Model::create
     * @param  Closure(Model, array<string, mixed>): Model|null  $updater  alteração da tela no lugar de $model->update
     * @param  Closure(Model): ?string|null  $beforeDelete  regra da tela antes de excluir; devolve o motivo do bloqueio ou null
     * @param  Closure(AiAssistantContext): list<Tool>|null  $extraTools  tools específicas da tela (ex.: consulta de CNPJ)
     * @param  Closure(Model): array<string, mixed>|null  $present  colunas extras de leitura (nomes de relações, rótulos) acrescentadas a cada linha
     * @param  EntityType|null  $statusEntity  catálogo de situações (status_definitions) da coluna status: consultas trazem o nome cadastrado
     * @param  Closure(Builder, Request, array<string, mixed>, SimpleFieldQlService): mixed|null  $filterUsing  filtro próprio da listagem (busca + TQL com campos calculados) no lugar do filtro genérico
     * @param  Closure(Builder, string, array<string, mixed>, SimpleFieldQlService): ?string|null  $validateTqlUsing  validação do TQL quando a tela tem campos calculados (acompanha $filterUsing)
     * @param  string  $domain  domínio das ferramentas inteligentes do copiloto (CapabilityScope::DOMAIN_*); cadastros ficam em settings
     * @param  array<string, string>  $views  outras telas (rota => descrição) atendidas pelo mesmo copiloto sem tabela para filtrar, ex.: agenda, mapa
     * @param  array<string, string>  $sumColumns  colunas de valor somadas pelo servidor nas consultas (coluna => rótulo); o modelo nunca soma
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $entityLabel,
        public readonly string $entityType,
        public readonly string $route,
        public readonly string $model,
        public readonly array $permissions,
        public readonly array $fields,
        public readonly array $searchColumns,
        public readonly array $listColumns,
        public readonly Closure $tqlFields,
        public readonly ?string $storeRequest = null,
        public readonly ?string $updateRequest = null,
        public readonly ?string $routeParameter = null,
        public readonly string $displayColumn = 'name',
        public readonly array $relations = [],
        public readonly array $rules = [],
        public readonly array $with = [],
        public readonly string $defaultSort = 'name',
        public readonly ?Closure $scope = null,
        public readonly string $description = '',
        public readonly bool $listFilter = false,
        public readonly ?Closure $searchUsing = null,
        public readonly ?Closure $creator = null,
        public readonly ?Closure $updater = null,
        public readonly ?Closure $beforeDelete = null,
        public readonly ?Closure $extraTools = null,
        public readonly ?EntityType $statusEntity = null,
        public readonly ?Closure $present = null,
        public readonly array $sumColumns = [],
        public readonly ?Closure $filterUsing = null,
        public readonly array $views = [],
        public readonly ?Closure $validateTqlUsing = null,
        public readonly string $domain = 'settings',
    ) {}

    /**
     * Erro do TQL proposto para esta tela, com a mesma regra da listagem (campos calculados inclusos), ou null.
     */
    public function tqlError(string $tql): ?string
    {
        if (trim($tql) === '') {
            return null;
        }

        $tqlService = app(SimpleFieldQlService::class);
        $fields = ($this->tqlFields)();

        return $this->validateTqlUsing !== null
            ? ($this->validateTqlUsing)($this->query(), $tql, $fields, $tqlService)
            : $tqlService->validate($this->query(), $tql, $fields);
    }

    /**
     * Descrição da visão (agenda, mapa, painel) quando a rota é uma delas e não a listagem do cadastro.
     */
    public function viewFor(?string $route): ?string
    {
        return is_string($route) ? ($this->views[$route] ?? null) : null;
    }

    /**
     * Rótulo curto do campo para a prévia do cartão de confirmação.
     */
    public function fieldLabel(string $field): string
    {
        $known = [
            'code' => 'Código', 'name' => 'Nome', 'active' => 'Ativo', 'type' => 'Tipo', 'scope' => 'Uso',
            'auto_confirm' => 'Confirmação automática', 'cnab_layout' => 'Layout CNAB', 'cnab_enabled' => 'CNAB habilitado',
        ];

        if (isset($known[$field])) {
            return $known[$field];
        }

        if (isset($this->relations[$field])) {
            return ucfirst($this->relations[$field]['label']);
        }

        $description = $this->fields[$field] ?? '';

        return $description !== '' && ! str_contains($description, '|')
            ? trim((string) preg_split('/\s*[,(:]/', $description)[0])
            : ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRecord(array $data): Model
    {
        return $this->creator !== null ? ($this->creator)($data) : ($this->model)::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRecord(Model $record, array $data): Model
    {
        if ($this->updater !== null) {
            return ($this->updater)($record, $data);
        }

        $record->update($data);

        return $record;
    }

    /**
     * @return list<Tool>
     */
    public function extraToolsFor(AiAssistantContext $context): array
    {
        return $this->extraTools !== null ? array_values(($this->extraTools)($context)) : [];
    }

    public function canCreate(): bool
    {
        return $this->storeRequest !== null && ($this->permissions['create'] ?? null) !== null;
    }

    public function canUpdate(): bool
    {
        return $this->updateRequest !== null && ($this->permissions['update'] ?? null) !== null;
    }

    public function canDelete(): bool
    {
        return ($this->permissions['delete'] ?? null) !== null;
    }

    /**
     * @return Builder<Model>
     */
    public function query(): Builder
    {
        $query = ($this->model)::query()->with($this->with);

        if ($this->scope !== null) {
            ($this->scope)($query);
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    public function summarize(Model $record): array
    {
        $row = ['id' => $record->getKey()];

        foreach ($this->listColumns as $column) {
            $row[$column] = $record->getAttribute($column);
        }

        if ($this->statusEntity !== null) {
            $row['status_label'] = $record->getAttribute('status_label') ?? $record->getAttribute('status');
        }

        foreach ($this->relations as $foreignKey => $relation) {
            $relationName = str_replace('_id', '', $foreignKey);
            $related = $record->relationLoaded($relationName) ? $record->getRelation($relationName) : null;

            if ($related instanceof Model) {
                $row[$relationName] = $related->getAttribute($relation['display'] ?? 'name');
            }
        }

        return $this->present !== null ? [...$row, ...($this->present)($record)] : $row;
    }
}
