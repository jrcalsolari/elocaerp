<?php

namespace App\Cnab\Banks\Caixa;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;
use App\Cnab\Banks\Concerns\LaravelBoleto400Adapter;
use App\Cnab\Banks\Concerns\UsesLaravelBoleto;
use App\Cnab\Banks\OccurrenceMap;
use Eduardokum\LaravelBoleto\Boleto\Banco\Caixa;

class Adapter extends AbstractBankAdapter
{
    use LaravelBoleto400Adapter;
    use UsesLaravelBoleto;

    public static function bankCode(): string
    {
        return '104';
    }

    public static function slug(): string
    {
        return 'Caixa';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Caixa Econômica',
            layouts: ['cnab400'],
            features: ['boleto', 'remessa', 'retorno'],
            remittance: true,
            return: true,
            boleto: true,
            requiredAccountFields: [
                0 => 'beneficiary_code',
                1 => 'wallet',
            ],
        );
    }

    protected function boletoClass(): string
    {
        return Caixa::class;
    }

    protected function remessaClass(): string
    {
        return \Eduardokum\LaravelBoleto\Cnab\Remessa\Banco\Caixa::class;
    }

    protected function occurrenceMap(): OccurrenceMap
    {
        return OccurrenceMap::febraban400();
    }
}
