<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class StoreSupplierPartnerRequest extends StorePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Supplier;
    }
}
