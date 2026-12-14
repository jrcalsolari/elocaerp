<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionCommercialDocumentRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::enum(CommercialDocumentStatus::class)],
            // QA2-COM-055 (RN-AUD-05): cancelar pela situação pede o mesmo motivo do "Cancelar" (o serviço exige).
            'reason' => ['nullable', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'motivo do cancelamento'];
    }
}
