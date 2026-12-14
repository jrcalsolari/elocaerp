<?php

namespace App\Support\Status;

use Illuminate\Database\Eloquent\Model;

/**
 * Executa a mudança de estado base de um registro com os efeitos do módulo
 * (lançamento, estoque, fiscal, notificações). Chamado pelo StatusWorkflowService
 * só depois que a transição foi validada (workflow, permissão, comentário, campos, condição).
 */
interface StatusBaseHandler
{
    public function changeBase(Model $record, string $toBase): Model;
}
