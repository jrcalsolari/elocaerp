<?php

namespace App\Services\Financial;

use App\Models\FinancialTitle;
use InvalidArgumentException;

final class FinancialTitleOriginPolicy
{
    public const DIRECT_ACTION_MESSAGE =
        'Este título foi gerado por um documento comercial. Cancele ou estorne pelo documento de origem.';

    public static function hasDocumentOrigin(FinancialTitle $title): bool
    {
        return filled($title->commercial_document_id) || filled($title->billing_cycle_id);
    }

    public static function assertAllowsDirectCancelOrReverse(FinancialTitle $title): void
    {
        if (self::hasDocumentOrigin($title) && ! filled($title->billing_cycle_id)) {
            throw new InvalidArgumentException(self::DIRECT_ACTION_MESSAGE);
        }
    }

    public static function assertAllowsSettlementReversal(FinancialTitle $title): void
    {
        if (self::hasDocumentOrigin($title) && ! filled($title->billing_cycle_id)) {
            throw new InvalidArgumentException(self::DIRECT_ACTION_MESSAGE);
        }
    }
}
