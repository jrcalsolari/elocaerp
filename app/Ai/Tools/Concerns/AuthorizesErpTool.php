<?php

namespace App\Ai\Tools\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

trait AuthorizesErpTool
{
    protected function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    protected function checkPermission(?string $permission): ?string
    {
        if ($permission === null) {
            return null;
        }

        if (! $this->user()->can($permission)) {
            return $this->json(['error' => "Sem permissão para esta operação ({$permission})."]);
        }

        return null;
    }

    protected function json(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    protected function permissionForDrilldownScope(string $scope): string
    {
        if (str_starts_with($scope, 'receivable_') || str_starts_with($scope, 'payable_')) {
            return 'financial.titles.view';
        }

        if (str_starts_with($scope, 'tickets_')) {
            return 'tickets.view';
        }

        if (str_starts_with($scope, 'stock_')) {
            return 'stock.view';
        }

        if (str_starts_with($scope, 'fiscal_') || str_starts_with($scope, 'billing_')) {
            return 'fiscal.documents.view';
        }

        return 'commercial.documents.view';
    }

    protected function permissionForCockpitTab(string $tabId): string
    {
        return match ($tabId) {
            'financeiro' => 'financial.titles.view',
            'estoque' => 'stock.view',
            'fiscal' => 'fiscal.documents.view',
            'atendimentos' => 'tickets.view',
            default => 'commercial.documents.view',
        };
    }
}
