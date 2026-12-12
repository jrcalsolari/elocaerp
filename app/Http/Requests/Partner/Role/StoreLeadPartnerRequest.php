<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class StoreLeadPartnerRequest extends StorePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Lead;
    }
}
