<?php

namespace App\Cnab\Banks;

use App\Cnab\BankCapability;
use App\Cnab\BankSlipPayload;
use App\Cnab\Contracts\CnabBankAdapter;
use App\Cnab\Dto\CnabInstructions;
use App\Cnab\Dto\RemittanceContext;
use App\Cnab\Dto\ReturnItem;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use InvalidArgumentException;

abstract class AbstractBankAdapter implements CnabBankAdapter
{
    abstract public function capability(): BankCapability;

    public function buildSlip(
        FinancialTitle $title,
        FinancialAccount $account,
        Partner $payer,
        string $ourNumber,
        ?CnabInstructions $instructions = null,
    ): BankSlipPayload {
        throw new InvalidArgumentException('Banco '.$this::slug().' não suporta geração de boleto.');
    }

    /**
     * @param  list<RemittanceContext>  $items
     */
    public function generateRemittance(
        FinancialAccount $account,
        array $items,
        int $remittanceSequence,
    ): string {
        throw new InvalidArgumentException('Banco '.$this::slug().' não suporta remessa CNAB.');
    }

    /**
     * @return list<ReturnItem>
     */
    public function parseReturn(string $fileContent): array
    {
        throw new InvalidArgumentException('Banco '.$this::slug().' não suporta retorno CNAB.');
    }
}
