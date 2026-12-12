<?php

namespace App\Services\Integrations\Inbound\Targets;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Destino curado de um webhook de entrada: grava sempre pelo serviço de domínio e valida com o FormRequest da tela.
 */
interface InboundTarget
{
    public function key(): string;

    public function label(): string;

    public function icon(): string;

    public function group(): string;

    public function description(): string;

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string;

    /**
     * Tabela principal (para descrições das colunas via comentários).
     */
    public function table(): string;

    /**
     * Grupos filhos aceitos (chave do array no payload do serviço → tabela e rótulo).
     *
     * @return array<string, array{label: string, table: ?string}>
     */
    public function children(): array;

    /**
     * Campos sugeridos primeiro na tela (além dos obrigatórios).
     *
     * @return list<string>
     */
    public function essentialFields(): array;

    /**
     * Campos do FormRequest que não fazem sentido em integração (ações de tela, controles internos).
     *
     * @return list<string>
     */
    public function hiddenFields(): array;

    /**
     * Campos obrigatórios que o destino deduz sozinho quando não mapeados (não viram pendência).
     *
     * @return list<string>
     */
    public function inferredFields(): array;

    /**
     * Valores aplicados antes do mapeamento (o mapeamento sobrescreve).
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * Valores sempre aplicados depois do mapeamento (ex.: tipo do título).
     *
     * @return array<string, mixed>
     */
    public function forcedValues(): array;

    /**
     * @return class-string<FormRequest>
     */
    public function storeRequest(): string;

    /**
     * @return class-string<FormRequest>
     */
    public function updateRequest(): string;

    /**
     * Nome do parâmetro de rota que o FormRequest de atualização lê ($this->route('...')).
     */
    public function updateRouteParameter(): ?string;

    /**
     * Nome de rota simulado na validação, para FormRequests que mudam regras conforme a rota (routeIs).
     */
    public function validationRouteName(bool $updating): ?string;

    /**
     * Ajusta o payload mapeado antes da validação (inferências específicas do destino).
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

    /**
     * Motivo pelo qual o registro não aceita alteração na situação atual; null quando pode atualizar.
     */
    public function lockReason(Model $record): ?string;

    /**
     * Rótulo curto do registro para o log (número, nome).
     */
    public function recordLabel(Model $record): string;

    /**
     * Rota da listagem onde o registro aparece (para link no log).
     */
    public function indexRoute(): ?string;

    public function permission(): string;

    public function isAvailable(): bool;
}
