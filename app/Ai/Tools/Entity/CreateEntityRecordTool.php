<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Runtime\FormRequestRunner;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateEntityRecordTool implements Approvable, Tool
{
    use ConfirmsBeforeMutating;
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        return "Cadastra {$this->spec->entityLabel}. Valida com as mesmas regras da tela: se faltar algo ou houver duplicidade, "
            .'devolve os erros na hora para você corrigir. Com dados válidos, o usuário confirma no cartão da interface.';
    }

    protected function mutationPermission(): string
    {
        return (string) $this->spec->permissions['create'];
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        if ($this->checkPermission($this->mutationPermission()) !== null || ! $this->validated($request)['valid']) {
            return false;
        }

        return Approval::required('Aguardando confirmação na interface.');
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->mutationPermission())) {
            return $error;
        }

        $validation = $this->validated($request);

        if (! $validation['valid']) {
            return $this->validationError($validation['errors']);
        }

        return $this->guardedWrite(function () use ($validation): string {
            $record = $this->spec->createRecord($validation['data']);
            $record->load($this->spec->with);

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
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, list<string>>}
     */
    private function validated(Request $request): array
    {
        $payload = $this->payload($request);

        return $this->rejectUnacceptedFields(app(FormRequestRunner::class)->validate((string) $this->spec->storeRequest, [
            'active' => true,
            ...$payload,
        ]), $payload);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Campos do cadastro, conforme DescribeEntityTool')->required(),
        ];
    }
}
