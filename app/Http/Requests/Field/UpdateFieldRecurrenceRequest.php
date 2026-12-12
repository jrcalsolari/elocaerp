<?php

namespace App\Http\Requests\Field;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFieldRecurrenceRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'field_activity_type_id' => ['nullable', 'uuid', Rule::exists('field_activity_types', 'id')],
            'partner_id' => ['nullable', 'uuid', Rule::exists('partners', 'id')],
            'rule' => ['nullable', 'array'],
            'next_run_on' => ['nullable', 'date'],
        ];
    }
}
