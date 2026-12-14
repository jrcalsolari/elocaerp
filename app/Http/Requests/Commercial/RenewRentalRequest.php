<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * QA2-COM-072: renovação da locação (nova data de fim e, opcionalmente, o valor do período renovado).
 */
class RenewRentalRequest extends FormRequest
{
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
            'end_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'end_date' => 'nova data de fim',
            'amount' => 'valor do período renovado',
            'notes' => 'observação',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $document = $this->route('commercialDocument');

            if (! $document instanceof CommercialDocument || $document->type !== CommercialDocumentType::Rental) {
                $validator->errors()->add('end_date', 'Documento informado não é uma locação.');
            }
        });
    }
}
