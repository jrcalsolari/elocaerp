<?php

namespace App\Services\Field;

use App\Models\FieldTechnician;
use App\Models\User;

class FieldTechnicianResolver
{
    public function forUser(?User $user): ?FieldTechnician
    {
        if ($user === null) {
            return null;
        }

        return FieldTechnician::query()
            ->whereNull('archived_at')
            ->where('tenant_member_id', $user->getKey())
            ->first();
    }
}
