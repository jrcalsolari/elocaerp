<?php

namespace App\Cnab\Banks\Concerns;

use App\Cnab\Banks\OccurrenceMap;
use App\Cnab\BankSlipPayload;
use App\Cnab\Dto\CnabInstructions;
use App\Cnab\Dto\RemittanceContext;
use App\Cnab\Dto\ReturnItem;
use App\Enums\CnabRemittanceMovement;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use Carbon\Carbon;
use Eduardokum\LaravelBoleto\Boleto\AbstractBoleto;
use Eduardokum\LaravelBoleto\Cnab\Remessa\AbstractCnab;
use Eduardokum\LaravelBoleto\Cnab\Remessa\Detalhe;
use Eduardokum\LaravelBoleto\Cnab\Retorno\Factory;
use Eduardokum\LaravelBoleto\Util;

trait LaravelBoleto400Adapter
{
    /** @return class-string<AbstractBoleto> */
    abstract protected function boletoClass(): string;

    /** @return class-string<AbstractCnab> */
    abstract protected function remessaClass(): string;

    abstract protected function occurrenceMap(): OccurrenceMap;

    public function buildSlip(
        FinancialTitle $title,
        FinancialAccount $account,
        Partner $payer,
        string $ourNumber,
        ?CnabInstructions $instructions = null,
    ): BankSlipPayload {
        $beneficiary = $this->beneficiaryFromAccount($account);

        /** @var AbstractBoleto $boleto */
        $boleto = app($this->boletoClass());
        $boleto->agencia = Util::onlyNumbers($account->agency);
        $boleto->conta = Util::onlyNumbers($account->account_number);
        $boleto->carteira = $account->wallet ?? '17';
        $boleto->numero = preg_replace('/\D/', '', $ourNumber) ?: $ourNumber;
        $boleto->nossoNumero = $ourNumber;
        $boleto->valor = (float) $title->remainingAmount() ?: (float) $title->amount;
        $boleto->dataVencimento = Carbon::parse($title->due_date);
        $boleto->dataDocumento = Carbon::parse($title->issue_date ?? now());
        $boleto->cedenteDocumento = $beneficiary['document'];
        $boleto->cedenteNome = $beneficiary['name'];
        $boleto->sacadoDocumento = Util::onlyNumbers($payer->document ?? '');
        $boleto->sacadoNome = $payer->name;
        $boleto->sacadoEndereco = $this->partnerAddressLine($payer);
        $boleto->sacadoCidadeUF = $this->partnerCityUf($payer);

        $this->applyAccountSpecificBoleto($boleto, $account);
        $this->applyInstructions($boleto, $instructions);

        try {
            $boleto->processar();
        } catch (\Throwable) {
            // Alguns layouts da lib 0.1 falham na linha digitável com certos convênios;
            // o slip segue válido para remessa com nosso número.
        }

        return $this->payloadFromBoleto($boleto, $instructions);
    }

    protected function applyAccountSpecificBoleto(AbstractBoleto $boleto, FinancialAccount $account): void
    {
        if (filled($account->convenio)) {
            $boleto->convenio = $account->convenio;
        }

        if (filled($account->wallet_variation)) {
            $boleto->nossoNumeroFormato = (int) $account->wallet_variation;
        }
    }

    /**
     * @param  list<RemittanceContext>  $items
     */
    public function generateRemittance(
        FinancialAccount $account,
        array $items,
        int $remittanceSequence,
    ): string {
        $beneficiary = $this->beneficiaryFromAccount($account);

        /** @var AbstractCnab $remessa */
        $remessa = app($this->remessaClass());
        $remessa->agencia = Util::onlyNumbers($account->agency);
        $remessa->conta = Util::onlyNumbers($account->account_number);
        $remessa->carteira = $account->wallet ?? '17';
        $remessa->cedenteDocumento = $beneficiary['document'];
        $remessa->cedenteNome = $beneficiary['name'];
        $remessa->idremessa = str_pad((string) $remittanceSequence, 7, '0', STR_PAD_LEFT);

        $this->applyAccountSpecificRemessa($remessa, $account);

        foreach ($items as $context) {
            $slip = $context->slip;
            $title = $slip->financialTitle;
            $payer = $title->partner;

            $detalhe = new Detalhe;
            $detalhe->numero = $slip->our_number;
            $detalhe->numeroDocumento = $slip->document_number ?: substr((string) $title->uuid, 0, 10);
            $detalhe->ocorrencia = $context->movement->value;
            $detalhe->dataVencimento = Carbon::parse($title->due_date);
            $detalhe->dataDocumento = Carbon::parse($title->issue_date ?? now());
            $detalhe->valor = (float) $title->remainingAmount() ?: (float) $title->amount;
            $detalhe->sacadoDocumento = Util::onlyNumbers($payer?->document ?? '');
            $detalhe->sacadoNome = $payer?->name ?? 'Pagador';
            $detalhe->sacadoEndereco = $payer ? $this->partnerAddressLine($payer) : '';
            $detalhe->sacadoCEP = Util::onlyNumbers($payer?->addresses()->first()?->zip_code ?? '');
            $detalhe->sacadoCidade = $payer?->addresses()->first()?->city ?? '';
            $detalhe->sacadoEstado = $payer?->addresses()->first()?->state ?? '';

            if ($context->movement === CnabRemittanceMovement::WriteOff) {
                $detalhe->ocorrencia = '02';
            }

            if ($context->instructions?->protestDays) {
                $detalhe->diasProtesto = $context->instructions->protestDays;
            }

            if ($context->instructions?->interestValue) {
                $detalhe->valorMora = $context->instructions->interestValue;
            }

            $remessa->addDetalhe($detalhe);
        }

        return $remessa->gerar();
    }

    protected function applyAccountSpecificRemessa(AbstractCnab $remessa, FinancialAccount $account): void
    {
        if (filled($account->convenio) && property_exists($remessa, 'convenio')) {
            $remessa->convenio = $account->convenio;
        }

        if (filled($account->wallet_variation) && property_exists($remessa, 'carteiraVariacao')) {
            $remessa->carteiraVariacao = $account->wallet_variation;
        }

        if (filled($account->beneficiary_code) && property_exists($remessa, 'cedenteCodigo')) {
            $remessa->cedenteCodigo = $account->beneficiary_code;
        }

        if (filled($account->client_code) && property_exists($remessa, 'contaRazao')) {
            $remessa->contaRazao = $account->client_code;
        }

        if (filled($account->transmission_code) && property_exists($remessa, 'codigoTransmissao')) {
            $remessa->codigoTransmissao = $account->transmission_code;
        }

        if (filled($account->beneficiary_code) && property_exists($remessa, 'cedenteCodigo')) {
            $remessa->cedenteCodigo = $account->beneficiary_code;
        }

        if (property_exists($remessa, 'range')) {
            $remessa->range = $account->posto ?? $account->wallet ?? '1';
        }
    }

    /**
     * @return list<ReturnItem>
     */
    public function parseReturn(string $fileContent): array
    {
        $tempPath = sys_get_temp_dir().'/cnab-ret-'.bin2hex(random_bytes(8)).'.ret';

        file_put_contents($tempPath, $fileContent);

        try {
            $retorno = Factory::make($tempPath);
            $retorno->processar();
            $items = [];

            foreach ($retorno->getDetalhes() as $detalhe) {
                $occurrence = $this->returnOccurrenceCode($detalhe);

                $ourNumber = $this->returnOurNumber($detalhe);

                $items[] = new ReturnItem(
                    ourNumber: trim($ourNumber),
                    occurrenceCode: $occurrence,
                    event: $this->occurrenceMap()->mapReturn($occurrence),
                    paidAmount: $this->returnPaidAmount($detalhe),
                    interestAmount: $this->returnFloatField($detalhe, 'valorMora'),
                    discountAmount: $this->returnFloatField($detalhe, 'valorDesconto'),
                    creditDate: $this->returnCreditDate($detalhe),
                );
            }

            return $items;
        } finally {
            @unlink($tempPath);
        }
    }

    protected function returnOccurrenceCode(object $detalhe): string
    {
        $value = $this->returnField($detalhe, 'ocorrencia');

        if ($value !== null && $value !== '') {
            return (string) $value;
        }

        return method_exists($detalhe, 'getLinha')
            ? substr($detalhe->getLinha(), 108, 2)
            : '00';
    }

    protected function returnOurNumber(object $detalhe): string
    {
        $value = $this->returnField($detalhe, 'nossoNumero');

        if ($value !== null && trim((string) $value) !== '') {
            return trim((string) $value);
        }

        return method_exists($detalhe, 'getLinha')
            ? trim(substr($detalhe->getLinha(), 62, 20))
            : '';
    }

    protected function returnPaidAmount(object $detalhe): ?float
    {
        $value = $this->returnFloatField($detalhe, 'valorRecebido');

        return $value !== null && $value > 0 ? $value : null;
    }

    protected function returnFloatField(object $detalhe, string $field): ?float
    {
        $value = $this->returnField($detalhe, $field);

        return $value !== null && $value !== '' ? (float) $value : null;
    }

    protected function returnCreditDate(object $detalhe): ?string
    {
        $value = $this->returnField($detalhe, 'dataOcorrencia');

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return null;
    }

    protected function returnField(object $detalhe, string $field): mixed
    {
        if (method_exists($detalhe, 'get')) {
            try {
                return $detalhe->get($field);
            } catch (\Throwable) {
            }
        }

        if (is_callable([$detalhe, 'get'.ucfirst($field)])) {
            try {
                return $detalhe->{'get'.ucfirst($field)}();
            } catch (\Throwable) {
            }
        }

        return null;
    }
}
