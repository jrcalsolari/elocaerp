<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class StoreRepresentativePartnerRequest extends StorePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Representative;
    }
}
