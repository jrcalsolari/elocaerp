<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class UpdateSupplierPartnerRequest extends UpdatePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Supplier;
    }
}
