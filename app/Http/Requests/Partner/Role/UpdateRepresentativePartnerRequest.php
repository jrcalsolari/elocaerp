<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class UpdateRepresentativePartnerRequest extends UpdatePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Representative;
    }
}
