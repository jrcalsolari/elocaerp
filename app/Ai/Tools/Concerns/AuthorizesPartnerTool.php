<?php

namespace App\Ai\Tools\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

trait AuthorizesPartnerTool
{
    protected function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    protected function checkPermission(string $permission): ?string
    {
        if (! $this->user()->can($permission)) {
            return $this->json(['error' => "Sem permissão para esta operação ({$permission})."]);
        }

        return null;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function checkPermissionAny(array $permissions): ?string
    {
        foreach ($permissions as $permission) {
            if ($this->user()->can($permission)) {
                return null;
            }
        }

        $list = implode(' ou ', $permissions);

        return $this->json(['error' => "Sem permissão para esta operação ({$list})."]);
    }

    protected function json(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
