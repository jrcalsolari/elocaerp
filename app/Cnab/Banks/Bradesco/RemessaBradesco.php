<?php

namespace App\Cnab\Banks\Bradesco;

use Eduardokum\LaravelBoleto\Cnab\Remessa\Banco\Bradesco;

/**
 * Corrige typo getAcencia() da lib eduardokum/laravel-boleto 0.1.
 */
class RemessaBradesco extends Bradesco
{
    public function getAcencia()
    {
        return $this->getAgencia();
    }
}
