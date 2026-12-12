<?php

namespace App\Cnab\Banks\Concerns;

use App\Cnab\BankSlipPayload;
use App\Cnab\Dto\CnabInstructions;
use App\Models\FinancialAccount;
use App\Models\Partner;
use Eduardokum\LaravelBoleto\Boleto\AbstractBoleto;
use Eduardokum\LaravelBoleto\Util;

trait UsesLaravelBoleto
{
    protected function partnerAddressLine(Partner $partner): string
    {
        $address = $partner->addresses()->where('is_primary', true)->first()
            ?? $partner->addresses()->first();

        if ($address === null) {
            return '';
        }

        $parts = array_filter([
            $address->street,
            $address->number,
            $address->neighborhood,
        ]);

        return implode(', ', $parts);
    }

    protected function partnerCityUf(Partner $partner): string
    {
        $address = $partner->addresses()->where('is_primary', true)->first()
            ?? $partner->addresses()->first();

        if ($address === null) {
            return '';
        }

        return trim(($address->city ?? '').'/'.($address->state ?? ''), '/');
    }

    protected function beneficiaryFromAccount(FinancialAccount $account): array
    {
        $branch = tenant('data') ?? [];

        return [
            'document' => Util::onlyNumbers($branch['cnpj'] ?? $branch['cpf'] ?? '00000000000000'),
            'name' => $branch['company_name'] ?? $branch['name'] ?? $account->name,
        ];
    }

    protected function applyInstructions(AbstractBoleto $boleto, ?CnabInstructions $instructions): void
    {
        if ($instructions === null) {
            return;
        }

        if ($instructions->interestValue !== null && $instructions->interestValue > 0) {
            $boleto->juros = $instructions->interestValue;
            $boleto->jurosApos = $instructions->interestAfterDays ?? 1;
        }

        if ($instructions->fineValue !== null && $instructions->fineValue > 0) {
            $boleto->multa = $instructions->fineValue;
        }

        if ($instructions->protestDays !== null && $instructions->protestDays > 0) {
            $boleto->diasProtesto = $instructions->protestDays;
        }

        foreach ($instructions->messages as $message) {
            $boleto->addInstrucao($message);
        }
    }

    protected function payloadFromBoleto(AbstractBoleto $boleto, ?CnabInstructions $instructions): BankSlipPayload
    {
        return new BankSlipPayload(
            ourNumber: (string) $boleto->getNossoNumero(),
            documentNumber: (string) ($boleto->numero ?? $boleto->getNossoNumero()),
            digitableLine: (string) $boleto->getLinha(),
            barcode: (string) $boleto->getCodigoBarras(),
            instructionsSnapshot: $instructions?->toArray() ?? [],
        );
    }
}
