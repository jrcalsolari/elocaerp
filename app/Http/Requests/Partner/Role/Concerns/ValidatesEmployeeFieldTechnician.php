<?php

namespace App\Http\Requests\Partner\Role\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesEmployeeFieldTechnician
{
    /**
     * @return array<string, mixed>
     */
    protected function employeeFieldTechnicianRules(): array
    {
        return [
            'is_field_technician' => ['sometimes', 'boolean'],
            'field_technician' => ['nullable', 'array'],
            'field_technician.tenant_member_id' => ['nullable', 'uuid', Rule::exists('tenant_members', 'id')],
            'field_technician.license_active' => ['sometimes', 'boolean'],
            'field_technician.skill_ids' => ['nullable', 'array'],
            'field_technician.skill_ids.*' => ['uuid'],
        ];
    }
}
