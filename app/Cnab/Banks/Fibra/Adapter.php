<?php

namespace App\Cnab\Banks\Fibra;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;

class Adapter extends AbstractBankAdapter
{
    public static function bankCode(): string
    {
        return '224';
    }

    public static function slug(): string
    {
        return 'Fibra';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Fibra',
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
