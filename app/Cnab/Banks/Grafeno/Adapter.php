<?php

namespace App\Cnab\Banks\Grafeno;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;

class Adapter extends AbstractBankAdapter
{
    public static function bankCode(): string
    {
        return '274';
    }

    public static function slug(): string
    {
        return 'Grafeno';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Grafeno',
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
