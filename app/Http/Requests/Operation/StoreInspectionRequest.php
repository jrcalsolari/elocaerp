<?php

namespace App\Http\Requests\Operation;

use App\Enums\CommercialDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInspectionRequest extends FormRequest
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
            'return_id' => [
                'nullable',
                Rule::exists('commercial_documents', 'id')->where('type', CommercialDocumentType::RentalReturn->value),
            ],
            'asset_id' => ['nullable', 'exists:assets,id'],
            'inspected_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
