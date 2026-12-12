<?php

namespace App\Support\Financial;

use App\Models\BankSlip;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\PaymentMethod;
use Illuminate\Support\Collection;

final class SettlementFormDefaults
{
    /**
     * @return array<string, mixed>
     */
    public static function eagerLoads(): array
    {
        return [
            'paymentMethod:id,name,financial_account_id',
            'paymentMethod.financialAccount:id,name',
            'currentSlip.financialAccount:id,name',
        ];
    }

    public static function apply(FinancialTitle $title): FinancialTitle
    {
        $title->setAttribute('settlement_payment_method_id', self::paymentMethodId($title));
        $title->setAttribute('settlement_financial_account_id', self::financialAccountId($title));
        $title->setAttribute('boleto_financial_account_id', self::boletoFinancialAccountId($title));

        return $title;
    }

    public static function paymentMethodId(FinancialTitle $title): ?string
    {
        if (filled($title->payment_method_id)) {
            return (string) $title->payment_method_id;
        }

        $slip = self::currentSlip($title);

        return filled($slip?->payment_method_id) ? (string) $slip->payment_method_id : null;
    }

    public static function financialAccountId(FinancialTitle $title): ?string
    {
        $slipAccount = self::boletoFinancialAccountId($title);

        if ($slipAccount) {
            return $slipAccount;
        }

        $methodAccount = $title->paymentMethod?->financial_account_id;

        return filled($methodAccount) ? (string) $methodAccount : null;
    }

    public static function boletoFinancialAccountId(FinancialTitle $title): ?string
    {
        $slip = self::currentSlip($title);

        return filled($slip?->financial_account_id) ? (string) $slip->financial_account_id : null;
    }

    /**
     * @param  Collection<int, FinancialAccount>  $accounts
     * @param  iterable<int, FinancialTitle>  $titles
     * @return Collection<int, FinancialAccount>
     */
    public static function mergeAccounts(Collection $accounts, iterable $titles): Collection
    {
        $byId = $accounts->keyBy(fn (FinancialAccount $account) => (string) $account->id);

        foreach ($titles as $title) {
            $account = self::resolveAccountModel($title);

            if ($account instanceof FinancialAccount && ! $byId->has((string) $account->id)) {
                $byId->put((string) $account->id, $account);
            }
        }

        return $byId->values();
    }

    /**
     * @param  Collection<int, PaymentMethod>  $methods
     * @param  iterable<int, FinancialTitle>  $titles
     * @return Collection<int, PaymentMethod>
     */
    public static function mergePaymentMethods(Collection $methods, iterable $titles): Collection
    {
        $byId = $methods->keyBy(fn (PaymentMethod $method) => (string) $method->id);

        foreach ($titles as $title) {
            $method = $title->paymentMethod;

            if ($method instanceof PaymentMethod && ! $byId->has((string) $method->id)) {
                $byId->put((string) $method->id, $method);
            }
        }

        return $byId->values();
    }

    private static function currentSlip(FinancialTitle $title): ?BankSlip
    {
        if ($title->relationLoaded('currentSlip')) {
            return $title->currentSlip;
        }

        return $title->currentBankSlip();
    }

    private static function resolveAccountModel(FinancialTitle $title): ?FinancialAccount
    {
        $slip = self::currentSlip($title);

        if ($slip?->relationLoaded('financialAccount') && $slip->financialAccount instanceof FinancialAccount) {
            return $slip->financialAccount;
        }

        $method = $title->paymentMethod;

        if ($method?->relationLoaded('financialAccount') && $method->financialAccount instanceof FinancialAccount) {
            return $method->financialAccount;
        }

        return null;
    }
}
