<?php

namespace App\Ai\Capabilities\Probes\Financial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Support\Collection;

/**
 * Possíveis pagamentos duplicados: mesmo fornecedor, mesmo valor e vencimentos próximos.
 */
class DuplicatePayablesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'financial.duplicate_payables';
    }

    public function label(): string
    {
        return 'Possíveis contas a pagar duplicadas';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->titleDirection === 'payable'
            || ($scope->domain === CapabilityScope::DOMAIN_FINANCIAL && $scope->titleDirection === null)
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $window = (int) config('ai_capabilities.duplicate_payable_window_days', 3);

        $query = $this->table('financial_titles')
            ->whereNull('deleted_at')
            ->where('type', 'payable')
            ->whereNotIn('status', ['cancelled'])
            ->whereNotNull('partner_id')
            ->where('due_date', '>=', now()->subDays(180)->toDateString());

        if ($partnerId = $scope->recordId('partner')) {
            $query->where('partner_id', $partnerId);
        }

        // Candidatos: (fornecedor, valor) que aparecem mais de uma vez; a janela de datas é aplicada em PHP.
        $candidateKeys = (clone $query)
            ->select('partner_id', 'amount')
            ->groupBy('partner_id', 'amount')
            ->havingRaw('COUNT(*) > 1')
            ->limit(200)
            ->get();

        if ($candidateKeys->isEmpty()) {
            return ProbeResult::clear($this, 'Nenhuma conta a pagar com mesmo fornecedor e valor em datas próximas (últimos 180 dias).');
        }

        $titles = (clone $query)
            ->whereIn('partner_id', $candidateKeys->pluck('partner_id')->unique()->all())
            ->orderBy('due_date')
            ->get(['id', 'partner_id', 'amount', 'due_date', 'description', 'installment', 'installments_total']);

        $duplicates = $this->duplicatesWithinWindow($titles, $window);

        if ($duplicates->isEmpty()) {
            return ProbeResult::clear($this, "Nenhuma conta a pagar repetida com vencimentos em até {$window} dias de diferença.");
        }

        $extra = (float) $duplicates->sum('amount');

        return ProbeResult::attention(
            $this,
            "{$duplicates->count()} conta(s) a pagar com mesmo fornecedor e valor de outra, vencendo com até {$window} dia(s) de diferença ({$this->money($extra)}).",
            $duplicates->count(),
            $duplicates->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => $row->description ?: "Conta a pagar de {$row->due_date}",
            ])->values()->all(),
            ['window_days' => $window],
            $extra,
            ProbeResult::AMOUNT_SAVING,
            ['Duplicidade é suspeita, não confirmada: parcelas diferentes do mesmo contrato são ignoradas, mas confirme antes de cancelar.'],
        );
    }

    /**
     * Títulos que repetem fornecedor+valor de um anterior dentro da janela (o primeiro de cada grupo não conta).
     *
     * @return Collection<int, object>
     */
    private function duplicatesWithinWindow(Collection $titles, int $window): Collection
    {
        return $titles
            ->groupBy(fn ($row) => $row->partner_id.'|'.number_format((float) $row->amount, 2, '.', ''))
            ->flatMap(function (Collection $group) use ($window) {
                $flagged = [];
                $previous = null;

                foreach ($group->values() as $row) {
                    $isSeparateInstallment = (int) $row->installments_total > 1
                        && $previous !== null
                        && (int) $row->installment !== (int) $previous->installment;

                    if ($previous !== null
                        && ! $isSeparateInstallment
                        && abs(strtotime((string) $row->due_date) - strtotime((string) $previous->due_date)) <= $window * 86400) {
                        $flagged[] = $row;
                    }

                    $previous = $row;
                }

                return $flagged;
            })
            ->values();
    }
}
