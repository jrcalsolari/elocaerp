<?php

namespace App\Services\Fiscal;

use RuntimeException;

class SefazRateLimitedException extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Transmissão adiada para respeitar o limite da SEFAZ.');
    }
}
