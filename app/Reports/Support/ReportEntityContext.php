<?php

namespace App\Reports\Support;

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Reports\ReportDefinition;

final class ReportEntityContext
{
    /**
     * @return array{entity: ?EntityType, scope: ?FormRequiredScope}
     */
    public static function forDefinition(ReportDefinition $definition): array
    {
        return match ($definition->engine) {
            'partner' => [
                'entity' => EntityType::Partner,
                'scope' => FormRequiredScope::forPartnerRole(self::partnerRoleKind($definition)),
            ],
            'product' => [
                'entity' => EntityType::Product,
                'scope' => null,
            ],
            'asset' => [
                'entity' => EntityType::Asset,
                'scope' => FormRequiredScope::Asset,
            ],
            'financial', 'bank_slip' => [
                'entity' => EntityType::FinancialTitle,
                'scope' => self::financialScope($definition),
            ],
            'commercial_line' => [
                'entity' => EntityType::Product,
                'scope' => null,
            ],
            default => [
                'entity' => null,
                'scope' => null,
            ],
        };
    }

    private static function partnerRoleKind(ReportDefinition $definition): PartnerRoleKind
    {
        $role = (string) $definition->option('role', 'client');

        foreach (PartnerRoleKind::cases() as $kind) {
            if ($kind->serviceRoleKey() === $role) {
                return $kind;
            }
        }

        return PartnerRoleKind::Client;
    }

    private static function financialScope(ReportDefinition $definition): ?FormRequiredScope
    {
        $preset = (string) $definition->option('preset', '');

        return match ($preset) {
            'contas_receber' => FormRequiredScope::forFinancialTitleType(FinancialTitleType::Receivable),
            'contas_pagar' => FormRequiredScope::forFinancialTitleType(FinancialTitleType::Payable),
            default => null,
        };
    }
}
