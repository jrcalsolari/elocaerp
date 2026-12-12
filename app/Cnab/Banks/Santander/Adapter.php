<?php

namespace App\Cnab\Banks\Santander;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;
use App\Cnab\Banks\Concerns\LaravelBoleto400Adapter;
use App\Cnab\Banks\Concerns\UsesLaravelBoleto;
use App\Cnab\Banks\OccurrenceMap;
use App\Models\FinancialAccount;
use Eduardokum\LaravelBoleto\Boleto\AbstractBoleto;
use Eduardokum\LaravelBoleto\Boleto\Banco\Santander;
use Eduardokum\LaravelBoleto\Cnab\Remessa\AbstractCnab;

class Adapter extends AbstractBankAdapter
{
    use LaravelBoleto400Adapter {
        applyAccountSpecificBoleto as laravelApplyAccountSpecificBoleto;
        applyAccountSpecificRemessa as laravelApplyAccountSpecificRemessa;
    }
    use UsesLaravelBoleto;

    public static function bankCode(): string
    {
        return '033';
    }

    public static function slug(): string
    {
        return 'Santander';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'Santander',
            layouts: ['cnab400'],
            features: ['boleto', 'remessa', 'retorno'],
            remittance: true,
            return: true,
            boleto: true,
            requiredAccountFields: [
                0 => 'beneficiary_code',
                1 => 'wallet',
                2 => 'ios',
            ],
        );
    }

    protected function boletoClass(): string
    {
        return Santander::class;
    }

    protected function remessaClass(): string
    {
        return \Eduardokum\LaravelBoleto\Cnab\Remessa\Banco\Santander::class;
    }

    protected function occurrenceMap(): OccurrenceMap
    {
        return OccurrenceMap::febraban400();
    }

    protected function applyAccountSpecificBoleto(AbstractBoleto $boleto, FinancialAccount $account): void
    {
        $this->laravelApplyAccountSpecificBoleto($boleto, $account);

        if (filled($account->beneficiary_code) && property_exists($boleto, 'cedenteCodigo')) {
            $boleto->cedenteCodigo = $account->beneficiary_code;
        }
    }

    protected function applyAccountSpecificRemessa(AbstractCnab $remessa, FinancialAccount $account): void
    {
        $this->laravelApplyAccountSpecificRemessa($remessa, $account);

        // CNAB 400 Santander: posição 108 aceita 1 dígito (tipo carteira), não 101/102.
        $remessa->carteira = '1';
    }
}
