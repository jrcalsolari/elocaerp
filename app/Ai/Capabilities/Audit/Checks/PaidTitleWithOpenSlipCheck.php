<?php

namespace App\Ai\Capabilities\Audit\Checks;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditResult;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Título já pago com boleto ainda registrado no banco: o cliente pode pagar de novo
 * (falta pedir a baixa do boleto).
 */
class PaidTitleWithOpenSlipCheck implements AuditCheck
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'audit.paid_title_open_slip';
    }

    public function label(): string
    {
        return 'Títulos pagos com boleto ainda registrado no banco';
    }

    public function permission(): string
    {
        return 'financial.boletos.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->agentKey === 'bank-slips' || $scope->titleDirection === 'receivable';
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $query = $this->table('bank_slips')
            ->join('financial_titles', 'financial_titles.id', '=', 'bank_slips.financial_title_id')
            ->whereNull('financial_titles.deleted_at')
            ->where('bank_slips.is_current', true)
            ->whereIn('bank_slips.status', ['remitted', 'registered'])
            ->where('financial_titles.status', 'paid');

        if ($titleId = $scope->recordId('financial_title')) {
            $query->where('financial_titles.id', $titleId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return AuditResult::passed($this, 'Nenhum título pago está com boleto ainda registrado no banco.');
        }

        $rows = (clone $query)->orderByDesc('financial_titles.updated_at')->limit(10)
            ->get(['financial_titles.id', 'financial_titles.description', 'bank_slips.our_number']);

        return AuditResult::failed(
            $this,
            "{$count} título(s) pago(s) com boleto ainda registrado: peça a baixa no banco para evitar pagamento em dobro.",
            'high',
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => ($row->description ?: 'Título').' · boleto '.($row->our_number ?: 's/ nosso número'),
            ])->all(),
        );
    }
}
