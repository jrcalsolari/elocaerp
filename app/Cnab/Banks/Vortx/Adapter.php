<?php

namespace App\Cnab\Banks\Vortx;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;

class Adapter extends AbstractBankAdapter
{
    public static function bankCode(): string
    {
        return '310';
    }

    public static function slug(): string
    {
        return 'Vortx';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Vortx',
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
