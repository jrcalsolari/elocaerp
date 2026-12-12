<?php

namespace App\Cnab\Dto;

use App\Enums\CnabRemittanceMovement;
use App\Models\BankSlip;

final class RemittanceContext
{
    public function __construct(
        public BankSlip $slip,
        public CnabRemittanceMovement $movement = CnabRemittanceMovement::Entry,
        public ?CnabInstructions $instructions = null,
    ) {}
}
