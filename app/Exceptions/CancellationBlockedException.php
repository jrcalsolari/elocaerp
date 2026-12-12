<?php

namespace App\Exceptions;

use Exception;

class CancellationBlockedException extends Exception
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(array $reasons, ?string $entityLabel = null)
    {
        $list = implode(', ', $reasons);
        $prefix = $entityLabel
            ? "Não é possível cancelar {$entityLabel}: "
            : 'Não é possível cancelar: ';

        parent::__construct($prefix.$list.'.');
    }
}
