<?php

namespace App\Cnab\Banks\Bradesco;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;
use App\Cnab\Banks\Concerns\LaravelBoleto400Adapter;
use App\Cnab\Banks\Concerns\UsesLaravelBoleto;
use App\Cnab\Banks\OccurrenceMap;
use Eduardokum\LaravelBoleto\Boleto\Banco\Bradesco;

class Adapter extends AbstractBankAdapter
{
    use LaravelBoleto400Adapter;
    use UsesLaravelBoleto;

    public static function bankCode(): string
    {
        return '237';
    }

    public static function slug(): string
    {
        return 'Bradesco';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Bradesco',
            layouts: ['cnab400'],
            features: ['boleto', 'remessa', 'retorno'],
            remittance: true,
            return: true,
            boleto: true,
            requiredAccountFields: [
                0 => 'wallet',
            ],
        );
    }

    protected function boletoClass(): string
    {
        return Bradesco::class;
    }

    protected function remessaClass(): string
    {
        return RemessaBradesco::class;
    }

    protected function occurrenceMap(): OccurrenceMap
    {
        return OccurrenceMap::febraban400();
    }
}
