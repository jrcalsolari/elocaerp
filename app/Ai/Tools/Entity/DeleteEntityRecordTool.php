<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use App\Exceptions\DeletionBlockedException;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteEntityRecordTool implements Approvable, Tool
{
    use ConfirmsBeforeMutating;
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        return "Exclui {$this->spec->entityLabel}. A exclusão é bloqueada se houver registros dependentes. "
            .'O usuário confirma no cartão da interface.';
    }

    protected function mutationPermission(): string
    {
        return (string) $this->spec->permissions['delete'];
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        if ($this->checkPermission($this->mutationPermission()) !== null || $this->findRecord($request) === null) {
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

        $summary = $this->spec->summarize($record);

        return $this->guardedWrite(function () use ($record, $summary): string {
            $blocked = $this->spec->beforeDelete !== null ? ($this->spec->beforeDelete)($record) : null;

            if (is_string($blocked) && $blocked !== '') {
                return $this->json(['error' => $blocked]);
            }

            try {
                app(EntityDeletionService::class)->delete($record);
            } catch (DeletionBlockedException $exception) {
                return $this->json(['error' => $exception->getMessage()]);
            }

            return $this->json([
                'success' => true,
                'record' => $summary,
                'name' => $summary[$this->spec->displayColumn] ?? null,
                'ui_actions' => [
                    ['type' => 'reload_list'],
                ],
            ]);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('UUID do registro (de QueryEntityTool ou do registro citado na conversa)')->required(),
        ];
    }
}
