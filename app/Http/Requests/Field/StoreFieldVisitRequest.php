<?php

namespace App\Http\Requests\Field;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFieldVisitRequest extends FormRequest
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
            'commercial_document_id' => ['required', 'uuid', Rule::exists('commercial_documents', 'id')],
            'field_activity_type_id' => ['nullable', 'uuid', Rule::exists('field_activity_types', 'id')],
            'partner_address_id' => ['nullable', 'uuid', Rule::exists('partner_addresses', 'id')],
            'scheduled_at' => ['nullable', 'date'],
            'responsible_technician_id' => ['nullable', 'uuid', Rule::exists('field_technicians', 'id')],
            'secondary_technician_ids' => ['nullable', 'array'],
            'secondary_technician_ids.*' => ['uuid', Rule::exists('field_technicians', 'id')],
        ];
    }
}
