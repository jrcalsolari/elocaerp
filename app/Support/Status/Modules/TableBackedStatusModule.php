<?php

namespace App\Support\Status\Modules;

use App\Support\Status\AbstractStatusModule;

/**
 * Módulos cujos registros moram em uma tabela própria (sem discriminador de tipo).
 */
abstract class TableBackedStatusModule extends AbstractStatusModule
{
    abstract protected function table(): string;

    public function recordTable(): ?string
    {
        return $this->table();
    }
}
