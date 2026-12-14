<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Programação de cobrança de uma locação que ficou sem ela (ex.: criada antes do padrão ou com vencimento vazio).
 */
class DefineRentalBillingScheduleRequest extends FormRequest
{
    /** QA2-COM-069: locação encerrada sem ciclos ainda pode ter a cobrança dos dias usados programada. */
    private const CLOSED_STATUSES = ['draft', 'cancelled', 'reversed'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Decisão de 2026-12-14: o vencimento sai do período cobrável; a data informada só liga a cobrança.
            'billing_next_due_date' => ['nullable', 'date'],
            'invoice_generate_days_before' => ['nullable', 'integer', 'min:0', 'max:30'],
            'billing_frequency' => ['nullable', 'string', 'in:1 day,7 days,15 days,20 days,1 month,2 months,3 months,6 months,1 year'],
            'billing_repeat_mode' => ['nullable', 'string', 'in:forever,until_date,count'],
            'billing_repeat_until' => ['nullable', 'date', 'required_if:billing_repeat_mode,until_date'],
            'billing_repeat_count' => ['nullable', 'integer', 'min:1', 'max:120', 'required_if:billing_repeat_mode,count'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'billing_next_due_date' => 'primeiro vencimento',
            'invoice_generate_days_before' => 'dias de antecedência da fatura',
            'billing_frequency' => 'frequência de cobrança',
            'billing_repeat_mode' => 'repetição',
            'billing_repeat_until' => 'repetir até',
            'billing_repeat_count' => 'quantidade de cobranças',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var CommercialDocument|null $document */
            $document = $this->route('commercialDocument');

            if (! $document instanceof CommercialDocument || $document->type !== CommercialDocumentType::Rental) {
                $validator->errors()->add('billing_next_due_date', 'Documento informado não é uma locação.');

                return;
            }

            $status = $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status;

            if (in_array($status, self::CLOSED_STATUSES, true)) {
                $validator->errors()->add('billing_next_due_date', $status === 'draft'
                    ? 'Rascunho: defina a cobrança editando a locação.'
                    : 'Locação cancelada não recebe programação de cobrança.');

                return;
            }

            if ($document->billingCycles()->exists()) {
                $validator->errors()->add('billing_next_due_date', 'A locação já tem ciclos de cobrança. Ajuste-os na tela de faturamento.');
            }
        });
    }
}
