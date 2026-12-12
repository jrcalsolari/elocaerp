<?php

namespace App\Services\Cnab;

use App\Cnab\CnabBankAdapterFactory;
use App\Cnab\Dto\CnabInstructions;
use App\Enums\BankSlipStatus;
use App\Models\BankSlip;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BankSlipGenerationService
{
    public function generateForTitle(
        FinancialTitle $title,
        ?FinancialAccount $account = null,
        ?PaymentMethod $paymentMethod = null,
        ?CnabInstructions $instructions = null,
    ): BankSlip {
        if ($title->type->value !== 'receivable') {
            throw new InvalidArgumentException('Somente títulos a receber geram boleto.');
        }

        if ($title->status === 'cancelled') {
            throw new InvalidArgumentException('Título cancelado não pode gerar boleto.');
        }

        $paymentMethod ??= $title->paymentMethod;
        $account ??= $paymentMethod?->financialAccount;

        if ($account === null || ! $account->cnab_enabled) {
            throw new InvalidArgumentException('Conta bancária CNAB não configurada.');
        }

        $title->loadMissing('partner.addresses');

        if ($title->partner === null) {
            throw new InvalidArgumentException('Título sem parceiro pagador.');
        }

        $adapter = CnabBankAdapterFactory::forBankCode((string) $account->bank_code);

        if (! $adapter->capability()->boleto) {
            throw new InvalidArgumentException('Banco não suporta geração de boleto.');
        }

        $instructions ??= CnabInstructions::fromArray($account->default_instructions)
            ?? $this->instructionsFromPaymentMethod($paymentMethod);

        return DB::transaction(function () use ($title, $account, $paymentMethod, $adapter, $instructions) {
            $account = FinancialAccount::query()->lockForUpdate()->findOrFail($account->id);

            BankSlip::query()
                ->where('financial_title_id', $title->id)
                ->where('is_current', true)
                ->update(['is_current' => false]);

            $ourNumber = str_pad((string) $account->next_our_number, 11, '0', STR_PAD_LEFT);
            $account->increment('next_our_number');

            $payload = $adapter->buildSlip(
                $title,
                $account,
                $title->partner,
                $ourNumber,
                $instructions,
            );

            return BankSlip::query()->create([
                'financial_title_id' => $title->id,
                'financial_account_id' => $account->id,
                'payment_method_id' => $paymentMethod?->id,
                'our_number' => $payload->ourNumber,
                'document_number' => $payload->documentNumber,
                'digitable_line' => $payload->digitableLine,
                'barcode' => $payload->barcode,
                'status' => BankSlipStatus::Draft,
                'instructions_snapshot' => $payload->instructionsSnapshot,
                'is_current' => true,
            ]);
        });
    }

    public function ensureCurrentSlip(FinancialTitle $title): ?BankSlip
    {
        $existing = $title->currentBankSlip();

        if ($existing !== null) {
            return $existing;
        }

        if (! $this->canGenerate($title)) {
            return null;
        }

        return $this->generateForTitle($title);
    }

    public function canGenerate(FinancialTitle $title): bool
    {
        if ($title->type->value !== 'receivable' || $title->status === 'cancelled') {
            return false;
        }

        $method = $title->paymentMethod;

        if ($method !== null && ! $method->generates_bank_slip) {
            return false;
        }

        $account = $method?->financialAccount;

        if ($account === null || ! $account->cnab_enabled || blank($account->bank_code)) {
            return false;
        }

        try {
            $capability = CnabBankAdapterFactory::forBankCode((string) $account->bank_code)->capability();

            return $capability->boleto && ! $capability->pendingLayout;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function instructionsFromPaymentMethod(?PaymentMethod $method): ?CnabInstructions
    {
        if ($method === null) {
            return null;
        }

        return new CnabInstructions(
            interestType: $method->interest_percent ? 'percent_mes' : null,
            interestValue: $method->interest_percent ? (float) $method->interest_percent : null,
            fineType: $method->late_fee_percent ? 'percent' : null,
            fineValue: $method->late_fee_percent ? (float) $method->late_fee_percent : null,
            protestDays: $method->protest_days,
            negativationDays: $method->negativation_days,
            writeOffDays: $method->write_off_days,
        );
    }
}
