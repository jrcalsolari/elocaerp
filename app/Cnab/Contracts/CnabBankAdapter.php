<?php

namespace App\Cnab\Contracts;

use App\Cnab\BankCapability;
use App\Cnab\BankSlipPayload;
use App\Cnab\Dto\CnabInstructions;
use App\Cnab\Dto\RemittanceContext;
use App\Cnab\Dto\ReturnItem;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;

interface CnabBankAdapter
{
    public static function bankCode(): string;

    public static function slug(): string;

    public function capability(): BankCapability;

    public function buildSlip(
        FinancialTitle $title,
        FinancialAccount $account,
        Partner $payer,
        string $ourNumber,
        ?CnabInstructions $instructions = null,
    ): BankSlipPayload;

    /**
     * @param  list<RemittanceContext>  $items
     */
    public function generateRemittance(
        FinancialAccount $account,
        array $items,
        int $remittanceSequence,
    ): string;

    /**
     * @return list<ReturnItem>
     */
    public function parseReturn(string $fileContent): array;
}
