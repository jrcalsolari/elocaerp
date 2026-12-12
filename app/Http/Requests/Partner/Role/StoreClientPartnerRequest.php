<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class StoreClientPartnerRequest extends StorePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Client;
    }
}
