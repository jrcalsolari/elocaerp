<?php

namespace App\Http\Requests\Field;

use Illuminate\Validation\Rule;

class UpdateFieldTechnicianRequest extends StoreFieldTechnicianRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $technician = $this->route('fieldTechnician');

        return [
            'partner_id' => [
                'sometimes',
                'uuid',
                Rule::exists('partners', 'id')->where('is_employee', true),
                Rule::unique('field_technicians', 'partner_id')->ignore($technician?->id),
            ],
            'license_active' => ['sometimes', 'boolean'],
            'tenant_member_id' => ['nullable', 'uuid', Rule::exists('tenant_members', 'id')],
            'skill_ids' => ['nullable', 'array'],
        ];
    }
}
