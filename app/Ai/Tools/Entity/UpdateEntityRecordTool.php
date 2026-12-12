<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Runtime\FormRequestRunner;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateEntityRecordTool implements Approvable, Tool
{
    use ConfirmsBeforeMutating;
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        return "Altera {$this->spec->entityLabel} existente. Envie só os campos que mudam; sem id, usa o último registro "
            .'citado na conversa. Valida com as regras da tela e o usuário confirma no cartão da interface.';
    }

    protected function mutationPermission(): string
    {
        return (string) $this->spec->permissions['update'];
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        $record = $this->findRecord($request);

        if ($this->checkPermission($this->mutationPermission()) !== null || $record === null
            || $this->payload($request) === [] || ! $this->validated($record, $request)['valid']) {
            return false;
        }

        return Approval::required('Aguardando confirmação na interface.');
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->mutationPermission())) {
            return $error;
        }

        $record = $this->findRecord($request);

        if ($record === null) {
            return $this->json(['error' => "Não encontrei o {$this->spec->entityLabel}. Use QueryEntityTool para achar o id."]);
        }

        if ($this->payload($request) === []) {
            return $this->json(['error' => 'Nenhum campo para alterar. Informe em payload só os campos que mudam ('.implode(', ', array_keys($this->spec->fields)).').']);
        }

        $validation = $this->validated($record, $request);

        if (! $validation['valid']) {
            return $this->validationError($validation['errors']);
        }

        return $this->guardedWrite(function () use ($record, $validation): string {
            $record = $this->spec->updateRecord($record, $validation['data']);
            $record->refresh()->load($this->spec->with);

            return $this->json([
                'success' => true,
                'record' => $this->spec->summarize($record),
                'name' => $record->getAttribute($this->spec->displayColumn),
                'remember' => $this->rememberPayload($record),
                'ui_actions' => [
                    ['type' => 'reload_list'],
                    ['type' => 'open_record', $this->spec->entityType.'_id' => $record->getKey()],
                ],
            ]);
        });
    }

    /**
     * Valida o registro completo (atual + alterações), como o formulário da tela faz ao salvar.
     *
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, list<string>>}
     */
    private function validated(Model $record, Request $request): array
    {
        $current = collect($record->attributesToArray())->only(array_keys($this->spec->fields))->all();
        $payload = $this->payload($request);

        return $this->rejectUnacceptedFields(app(FormRequestRunner::class)->validate(
            (string) $this->spec->updateRequest,
            [...$current, ...$payload],
            $this->spec->routeParameter,
            $record,
        ), $payload);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('UUID do registro (de QueryEntityTool ou do registro citado na conversa)')->required(),
            'payload' => $schema->object()->description('Somente os campos que mudam')->required(),
        ];
    }
}
