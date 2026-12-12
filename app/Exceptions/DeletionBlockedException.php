<?php

namespace App\Exceptions;

use Exception;

class DeletionBlockedException extends Exception
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(array $reasons, ?string $entityLabel = null)
    {
        $list = implode(', ', $reasons);
        $prefix = $entityLabel
            ? "Não é possível excluir {$entityLabel}: existem vínculos com "
            : 'Não é possível excluir: existem vínculos com ';

        parent::__construct($prefix.$list.'.');
    }
}
