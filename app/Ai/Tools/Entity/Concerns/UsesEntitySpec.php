<?php

namespace App\Ai\Tools\Entity\Concerns;

use App\Ai\Catalog\Entities\EntityAgentSpec;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait UsesEntitySpec
{
    use AuthorizesErpTool;

    public function __construct(
        protected readonly EntityAgentSpec $spec,
        protected readonly AiAssistantContext $context,
    ) {}

    /**
     * Registro alvo de uma gravação. O id é sempre explícito: a aprovação guarda os argumentos e é executada
     * depois, quando o contexto da conversa já pode apontar para outro registro.
     */
    protected function findRecord(Request $request): ?Model
    {
        $id = trim((string) $request->string('id'));

        if ($id === '' || ! Str::isUuid($id)) {
            return null;
        }

        return $this->spec->query()->find($id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(Request $request): array
    {
        $payload = $request->array('payload');

        return collect(is_array($payload) ? $payload : [])
            ->only(array_keys($this->spec->fields))
            ->all();
    }

    /**
     * @return array{type: string, entity: array<string, mixed>}
     */
    protected function rememberPayload(Model $record): array
    {
        return [
            'type' => $this->spec->entityType,
            'entity' => array_filter([
                'id' => $record->getKey(),
                'name' => $record->getAttribute($this->spec->displayColumn),
                'code' => $record->getAttribute('code'),
            ], fn ($value) => $value !== null),
        ];
    }

    /**
     * Campo enviado que o formulário da tela não aceita nesta operação (ex.: chave técnica na edição) seria
     * ignorado em silêncio depois da confirmação; vira erro antes do cartão.
     *
     * @param  array{valid: bool, data: array<string, mixed>, errors: array<string, list<string>>}  $validation
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, list<string>>}
     */
    protected function rejectUnacceptedFields(array $validation, array $payload): array
    {
        if (! $validation['valid']) {
            return $validation;
        }

        $ignored = array_values(array_diff(array_keys($payload), array_keys($validation['data'])));

        if ($ignored === []) {
            return $validation;
        }

        return [
            'valid' => false,
            'data' => [],
            'errors' => collect($ignored)
                ->mapWithKeys(fn (string $field) => [$field => ['Este campo não pode ser gravado nesta operação; altere pela tela.']])
                ->all(),
        ];
    }

    /**
     * Executa a gravação com as regras da tela; acesso negado (ex.: filial fora do alcance do usuário) vira erro para o agente.
     *
     * @param  Closure(): string  $write
     */
    protected function guardedWrite(Closure $write): string
    {
        try {
            return $write();
        } catch (HttpException $exception) {
            return $this->json(['error' => $exception->getMessage() ?: 'Sem permissão para esta operação.']);
        } catch (AuthorizationException) {
            return $this->json(['error' => 'Sem permissão para esta operação.']);
        }
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    protected function validationError(array $errors): string
    {
        return $this->json([
            'error' => 'Validação falhou. Corrija os campos e tente de novo.',
            'details' => $errors,
        ]);
    }
}
