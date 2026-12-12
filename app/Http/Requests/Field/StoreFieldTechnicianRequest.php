<?php

namespace App\Http\Requests\Field;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFieldTechnicianRequest extends FormRequest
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
            'partner_id' => [
                'required',
                'uuid',
                Rule::exists('partners', 'id')->where('is_employee', true),
                Rule::unique('field_technicians', 'partner_id'),
            ],
            'license_active' => ['sometimes', 'boolean'],
            'tenant_member_id' => ['nullable', 'uuid', Rule::exists('tenant_members', 'id')],
            'skill_ids' => ['nullable', 'array'],
        ];
    }
}
