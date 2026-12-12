<?php

namespace App\Cnab\Banks\Mercantil;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;

class Adapter extends AbstractBankAdapter
{
    public static function bankCode(): string
    {
        return '389';
    }

    public static function slug(): string
    {
        return 'Mercantil';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Mercantil do Brasil',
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
