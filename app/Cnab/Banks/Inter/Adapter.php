<?php

namespace App\Cnab\Banks\Inter;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;

class Adapter extends AbstractBankAdapter
{
    public static function bankCode(): string
    {
        return '077';
    }

    public static function slug(): string
    {
        return 'Inter';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Banco Inter',
            layouts: [],
            features: [],
            remittance: false,
            return: false,
            boleto: false,
            pendingLayout: true,
            requiredAccountFields: ['wallet'],
        );
    }
}
