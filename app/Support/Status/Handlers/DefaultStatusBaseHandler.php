<?php

namespace App\Support\Status\Handlers;

use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * Módulos sem efeitos colaterais na troca de estado base: só grava o novo estado.
 */
class DefaultStatusBaseHandler implements StatusBaseHandler
{
    public function changeBase(Model $record, string $toBase): Model
    {
        $record->update(['status' => $toBase]);

        return $record;
    }
}
