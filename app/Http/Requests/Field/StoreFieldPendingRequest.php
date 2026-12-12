<?php

namespace App\Http\Requests\Field;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFieldPendingRequest extends FormRequest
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
            'commercial_document_id' => ['nullable', 'uuid', Rule::exists('commercial_documents', 'id')],
            'field_visit_id' => ['nullable', 'uuid', Rule::exists('field_visits', 'id')],
            'asset_id' => ['nullable', 'uuid', Rule::exists('assets', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', 'string', 'max:30'],
            'visible_to_customer' => ['sometimes', 'boolean'],
            'due_at' => ['nullable', 'date'],
        ];
    }
}
