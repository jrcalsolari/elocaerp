<?php

namespace App\Cnab\Banks\Hsbc;

use App\Cnab\BankCapability;
use App\Cnab\Banks\AbstractBankAdapter;
use App\Cnab\Banks\Concerns\LaravelBoleto400Adapter;
use App\Cnab\Banks\Concerns\UsesLaravelBoleto;
use App\Cnab\Banks\OccurrenceMap;
use App\Models\FinancialAccount;
use Eduardokum\LaravelBoleto\Boleto\AbstractBoleto;
use Eduardokum\LaravelBoleto\Boleto\Banco\Hsbc;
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
        return '399';
    }

    public static function slug(): string
    {
        return 'Hsbc';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: 'HSBC',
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
        return Hsbc::class;
    }

    protected function remessaClass(): string
    {
        return \Eduardokum\LaravelBoleto\Cnab\Remessa\Banco\Hsbc::class;
    }

    protected function occurrenceMap(): OccurrenceMap
    {
        return OccurrenceMap::febraban400();
    }

    protected function applyAccountSpecificBoleto(AbstractBoleto $boleto, FinancialAccount $account): void
    {
        $this->laravelApplyAccountSpecificBoleto($boleto, $account);

        if (filled($account->posto) && property_exists($boleto, 'range')) {
            $boleto->range = $account->posto;
        }
    }

    protected function applyAccountSpecificRemessa(AbstractCnab $remessa, FinancialAccount $account): void
    {
        $this->laravelApplyAccountSpecificRemessa($remessa, $account);

        // CNAB 400 HSBC: posição 108 aceita 1 dígito.
        $remessa->carteira = '1';
    }
}
