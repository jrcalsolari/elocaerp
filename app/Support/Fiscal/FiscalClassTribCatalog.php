<?php

namespace App\Support\Fiscal;

use App\Models\FiscalClassTrib;
use App\Models\FiscalCstIbsCbs;

/**
 * Catálogo cClassTrib (IT 2025.002) para formulários — conexão central.
 *
 * @see https://dfe-portal.svrs.rs.gov.br/Cff/ClassificacaoTributaria
 */
final class FiscalClassTribCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function forForm(): array
    {
        return FiscalClassTrib::query()
            ->where('active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (FiscalClassTrib $row) => [
                'code' => $row->code,
                'cst_code' => $row->cst_code,
                'description' => $row->description,
                'ibs_reduction_percent' => $row->ibs_reduction_percent !== null ? (float) $row->ibs_reduction_percent : null,
                'cbs_reduction_percent' => $row->cbs_reduction_percent !== null ? (float) $row->cbs_reduction_percent : null,
                'indicators' => $row->indicatorMap(),
                'ind_nfe' => $row->ind_nfe,
                'ind_nfce' => $row->ind_nfce,
                'ind_nfse' => $row->ind_nfse,
                'valid_from' => $row->valid_from?->toDateString(),
                'valid_until' => $row->valid_until?->toDateString(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function cstForForm(): array
    {
        return FiscalCstIbsCbs::query()
            ->where('active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (FiscalCstIbsCbs $row) => [
                'code' => $row->code,
                'description' => $row->description,
                'exige_tributacao' => $row->exige_tributacao,
                'reducao_bc' => $row->reducao_bc,
                'reducao_aliquota' => $row->reducao_aliquota,
                'transferencia_credito' => $row->transferencia_credito,
                'diferimento' => $row->diferimento,
                'monofasica' => $row->monofasica,
                'credito_presumido_ibs_zfm' => $row->credito_presumido_ibs_zfm,
                'ajuste_competencia' => $row->ajuste_competencia,
            ])
            ->values()
            ->all();
    }
}
