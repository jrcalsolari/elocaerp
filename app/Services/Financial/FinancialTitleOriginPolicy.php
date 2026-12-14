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

    /**
     * QA2-FIN-006 (RN-FIN-03/04, RN-AUD-03): o estorno de uma baixa é sempre permitido, com motivo, também em título
     * gerado por documento comercial. É compensação (grava `financial_settlement_reversals` e o lançamento inverso no
     * caixa); o título e o documento continuam como estão, e o título volta a aberto. Só então o documento de origem
     * pode ser reaberto ou cancelado ("Estorne as baixas antes de…"). Cancelar ou estornar o próprio título segue
     * pelo documento de origem (`assertAllowsDirectCancelOrReverse`).
     */
    public static function assertAllowsSettlementReversal(FinancialTitle $title): void
    {
        // Sem restrição de origem: ver o PHPDoc.
    }
}
