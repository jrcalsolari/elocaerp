<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\Concerns\ValidatesEmployeeFieldTechnician;

class UpdateEmployeePartnerRequest extends UpdatePartnerRoleRequest
{
    use ValidatesEmployeeFieldTechnician;

    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Employee;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), $this->employeeFieldTechnicianRules());
    }
}
