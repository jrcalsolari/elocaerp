<?php

namespace App\Support\Commercial;

use App\Models\CommercialDocument;
use App\Models\PaymentMethod;
use App\Models\Warehouse;

class QuotationConversionContext
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function fromDocument(CommercialDocument $document, array $overrides = []): array
    {
        $metadata = $document->metadata ?? [];

        $context = [
            // QA2-COM-050 (RN-DSP-01): sem depósito gravado, o padrão da filial do orçamento.
            'warehouse_id' => $document->warehouse_id ?: Warehouse::defaultIdForBranch($document->branch_id),
            'payment_method' => $metadata['payment_method'] ?? null,
            'payment_method_id' => $metadata['payment_method_id'] ?? null,
            'payment_terms' => $metadata['payment_terms'] ?? 'cash',
            'installments_count' => $metadata['installments_count'] ?? 2,
            'start_date' => $document->start_date?->toDateString(),
            'end_date' => $document->end_date?->toDateString(),
            'billing_next_due_date' => $metadata['billing_next_due_date'] ?? null,
            'invoice_generate_days_before' => $metadata['invoice_generate_days_before'] ?? 5,
            'billing_frequency' => $metadata['billing_frequency'] ?? '1 month',
            'billing_repeat_mode' => $metadata['billing_repeat_mode'] ?? 'forever',
            'billing_repeat_until' => $metadata['billing_repeat_until'] ?? null,
            'billing_repeat_count' => $metadata['billing_repeat_count'] ?? 12,
            'billing_email_mode' => $metadata['billing_email_mode'] ?? 'none',
            'generate_first_invoice' => $metadata['generate_first_invoice'] ?? true,
            'cost_center_id' => $metadata['cost_center_id'] ?? $document->cost_center_id,
            'chart_of_account_id' => $metadata['chart_of_account_id'] ?? null,
        ];

        foreach ($overrides as $key => $value) {
            if ($value !== null && $value !== '') {
                $context[$key] = $value;
            }
        }

        $context['payment_method_id'] = self::resolvePaymentMethodId($context);

        return $context;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array{has_sale?: bool, has_rental?: bool}|null  $flags
     * @return array<string, string>
     */
    public static function missingFields(CommercialDocument $document, array $context, ?array $flags = null): array
    {
        $flags ??= QuotationItemClassifier::breakdown($document);
        $missing = [];

        if ($flags['has_sale'] ?? false) {
            if (! filled($context['warehouse_id'] ?? null)) {
                $missing['warehouse_id'] = 'Depósito da venda';
            }

            if (! filled($context['payment_method_id'] ?? null) && ! filled($context['payment_method'] ?? null)) {
                $missing['payment_method_id'] = 'Forma de pagamento da venda';
            }

            if (($context['payment_terms'] ?? 'cash') === 'installments' && (int) ($context['installments_count'] ?? 0) < 2) {
                $missing['installments_count'] = 'Número de parcelas da venda';
            }
        }

        if ($flags['has_rental'] ?? false) {
            if (! filled($context['start_date'] ?? null)) {
                $missing['start_date'] = 'Início da locação';
            }

            if (! filled($context['billing_next_due_date'] ?? null)) {
                $missing['billing_next_due_date'] = 'Próximo vencimento da locação';
            }

            if (! filled($context['billing_frequency'] ?? null)) {
                $missing['billing_frequency'] = 'Frequência de faturamento';
            }

            if (! filled($context['billing_repeat_mode'] ?? null)) {
                $missing['billing_repeat_mode'] = 'Repetição do faturamento';
            }

            if (($context['billing_repeat_mode'] ?? null) === 'until_date' && ! filled($context['billing_repeat_until'] ?? null)) {
                $missing['billing_repeat_until'] = 'Data final do faturamento';
            }

            if (($context['billing_repeat_mode'] ?? null) === 'count' && (int) ($context['billing_repeat_count'] ?? 0) < 1) {
                $missing['billing_repeat_count'] = 'Quantidade de faturas';
            }

            if (! filled($context['payment_method_id'] ?? null)) {
                $missing['payment_method_id'] = 'Forma de pagamento da locação';
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function resolvePaymentMethodId(array $context): ?string
    {
        $id = $context['payment_method_id'] ?? null;

        if (filled($id)) {
            return (string) $id;
        }

        $raw = $context['payment_method'] ?? null;

        if (! filled($raw)) {
            return null;
        }

        if (PaymentMethod::query()->whereKey($raw)->exists()) {
            return (string) $raw;
        }

        return PaymentMethod::query()->where('name', $raw)->value('id');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function paymentMethodName(array $context): ?string
    {
        $id = self::resolvePaymentMethodId($context);

        if ($id) {
            return PaymentMethod::query()->whereKey($id)->value('name');
        }

        $raw = $context['payment_method'] ?? null;

        return filled($raw) ? (string) $raw : null;
    }
}
