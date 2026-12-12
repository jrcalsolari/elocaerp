<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Enums\FinancialTitleType;
use App\Models\User;

/**
 * Permissões de títulos por direção (contas a receber × contas a pagar).
 *
 * - `financial.titles.{ação}` = ambos os lados (perfis antigos continuam com acesso total ao financeiro).
 * - `financial.receivables.{ação}` / `financial.payables.{ação}` = só um lado.
 * - Checagens genéricas (`financial.titles.view` em rotas de apoio, IA, exportações) passam com qualquer um dos lados;
 *   o recorte por direção é aplicado na policy e nas listagens.
 */
final class FinancialTitlePermissions
{
    /** @var list<string> */
    public const ACTIONS = ['view', 'create', 'update', 'delete', 'settle'];

    public const UMBRELLA_PREFIX = 'financial.titles';

    public const RECEIVABLE_PREFIX = 'financial.receivables';

    public const PAYABLE_PREFIX = 'financial.payables';

    /**
     * Permissão "ambos os lados" → permissões por direção.
     *
     * @return array<string, list<string>>
     */
    public static function implications(): array
    {
        $map = [];

        foreach (self::ACTIONS as $action) {
            $map[self::UMBRELLA_PREFIX.'.'.$action] = [
                self::RECEIVABLE_PREFIX.'.'.$action,
                self::PAYABLE_PREFIX.'.'.$action,
            ];
        }

        return $map;
    }

    public static function permissionFor(FinancialTitleType|string $type, string $action): string
    {
        $type = $type instanceof FinancialTitleType ? $type : FinancialTitleType::from($type);

        return ($type === FinancialTitleType::Payable ? self::PAYABLE_PREFIX : self::RECEIVABLE_PREFIX).'.'.$action;
    }

    /**
     * @param  FinancialTitleType|string|null  $type  null = qualquer direção
     */
    public static function allows(User $user, string $action, FinancialTitleType|string|null $type = null): bool
    {
        if ($type === null || $type === '') {
            return PermissionChecker::userCan($user, self::UMBRELLA_PREFIX.'.'.$action);
        }

        return PermissionChecker::userCan($user, self::permissionFor($type, $action));
    }

    /**
     * Direções que o usuário pode ver/agir.
     *
     * @return list<FinancialTitleType>
     */
    public static function allowedTypes(User $user, string $action = 'view'): array
    {
        return array_values(array_filter(
            FinancialTitleType::cases(),
            fn (FinancialTitleType $type) => self::allows($user, $action, $type),
        ));
    }
}
