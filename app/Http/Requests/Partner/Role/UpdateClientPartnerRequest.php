<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class UpdateClientPartnerRequest extends UpdatePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Client;
    }
}
