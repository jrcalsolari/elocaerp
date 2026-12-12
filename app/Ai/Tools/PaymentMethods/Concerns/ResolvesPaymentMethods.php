<?php

namespace App\Ai\Tools\PaymentMethods\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

trait ResolvesPaymentMethods
{
    protected function resolvePaymentMethod(Request $request, AiAssistantContext $context): PaymentMethod|string
    {
        $methodId = (string) $request->string('payment_method_id');

        if ($methodId === '' || ! Str::isUuid($methodId)) {
            $stored = $context->paymentMethodEntity()['id'] ?? null;
            $methodId = is_string($stored) ? $stored : '';
        }

        if ($methodId !== '' && Str::isUuid($methodId)) {
            $method = PaymentMethod::query()->find($methodId);

            if ($method) {
                return $method;
            }
        }

        $name = trim((string) $request->string('name'));

        if ($name !== '') {
            $method = PaymentMethod::query()->where('name', $name)->first();

            if ($method) {
                return $method;
            }
        }

        return $this->json(['error' => 'Forma de pagamento não encontrada. Use QueryPaymentMethodsTool.']);
    }

    protected function resolveFinancialAccountId(Request $request): ?string
    {
        $accountId = (string) $request->string('financial_account_id');

        if ($accountId !== '' && Str::isUuid($accountId)) {
            return FinancialAccount::query()->where('id', $accountId)->value('id');
        }

        $accountName = trim((string) $request->string('financial_account_name'));

        if ($accountName !== '') {
            return FinancialAccount::query()->where('name', $accountName)->value('id');
        }

        return null;
    }
}
