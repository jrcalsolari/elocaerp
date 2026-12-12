<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class UpdateLeadPartnerRequest extends UpdatePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Lead;
    }
}
