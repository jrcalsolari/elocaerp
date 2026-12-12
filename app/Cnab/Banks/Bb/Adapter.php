<?php

namespace App\Cnab\Banks\Bb;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;
use App\Cnab\Banks\Concerns\LaravelBoleto400Adapter;
use App\Cnab\Banks\Concerns\UsesLaravelBoleto;
use App\Cnab\Banks\OccurrenceMap;
use Eduardokum\LaravelBoleto\Boleto\Banco\Bb;

class Adapter extends AbstractBankAdapter
{
    use LaravelBoleto400Adapter;
    use UsesLaravelBoleto;

    public static function bankCode(): string
    {
        return '001';
    }

    public static function slug(): string
    {
        return 'Bb';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Banco do Brasil',
            layouts: ['cnab400'],
            features: ['boleto', 'remessa', 'retorno'],
            remittance: true,
            return: true,
            boleto: true,
            requiredAccountFields: [
                0 => 'convenio',
                1 => 'wallet',
                2 => 'wallet_variation',
            ],
        );
    }

    protected function boletoClass(): string
    {
        return Bb::class;
    }

    protected function remessaClass(): string
    {
        return \Eduardokum\LaravelBoleto\Cnab\Remessa\Banco\Bb::class;
    }

    protected function occurrenceMap(): OccurrenceMap
    {
        return OccurrenceMap::febraban400();
    }
}
