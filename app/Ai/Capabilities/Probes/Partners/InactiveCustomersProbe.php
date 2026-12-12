<?php

namespace App\Ai\Capabilities\Probes\Partners;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Support\Facades\DB;

/**
 * Clientes recorrentes (2+ vendas/locações) sem novo documento há N dias — oportunidade de reativação.
 */
class InactiveCustomersProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'partners.inactive_customers';
    }

    public function label(): string
    {
        return 'Clientes recorrentes que pararam de comprar ou locar';
    }

    public function permission(): string
    {
        return 'partners.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_PARTNERS
            || ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && ! $scope->hasRecord());
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $days = (int) config('ai_capabilities.inactive_customer_days', 90);
        $limitDate = now()->subDays($days)->toDateString();

        $query = $this->table('commercial_document_parties')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_parties.commercial_document_id')
            ->join('partners', 'partners.id', '=', 'commercial_document_parties.partner_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereNull('partners.deleted_at')
            ->whereIn('commercial_document_parties.role', ['customer', 'client'])
            ->whereIn('commercial_documents.type', ['sale', 'rental'])
            ->whereNotIn('commercial_documents.status', ['cancelled', 'draft']);

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($partnerId = $scope->recordId('partner')) {
            $query->where('partners.id', $partnerId);
        }

        $customers = $query
            ->select('partners.id', 'partners.name')
            ->selectRaw('COUNT(DISTINCT commercial_documents.id) AS documents')
            ->selectRaw('MAX(COALESCE(commercial_documents.issue_date, DATE(commercial_documents.created_at))) AS last_date')
            ->selectRaw('SUM(commercial_documents.total) AS lifetime_total')
            ->groupBy('partners.id', 'partners.name')
            ->havingRaw('COUNT(DISTINCT commercial_documents.id) >= 2')
            ->havingRaw('MAX(COALESCE(commercial_documents.issue_date, DATE(commercial_documents.created_at))) < ?', [$limitDate])
            ->orderByDesc(DB::raw('SUM(commercial_documents.total)'))
            ->limit(50)
            ->get();

        if ($customers->isEmpty()) {
            return ProbeResult::clear($this, "Nenhum cliente recorrente sem vendas ou locações há mais de {$days} dias.");
        }

        $averageTicket = $customers->sum(fn ($row) => (float) $row->lifetime_total / max(1, (int) $row->documents));

        return ProbeResult::attention(
            $this,
            "{$customers->count()} cliente(s) recorrente(s) sem nova venda ou locação há mais de {$days} dias.",
            $customers->count(),
            $customers->take(10)->map(fn ($row) => [
                'entity_type' => 'partner',
                'id' => $row->id,
                'label' => "{$row->name} (último: {$row->last_date})",
            ])->values()->all(),
            ['threshold_days' => $days],
            $averageTicket,
            ProbeResult::AMOUNT_COMMERCIAL_OPPORTUNITY,
            ['Valor = soma do ticket médio histórico de cada cliente (uma compra por cliente) — potencial, não garantido.'],
        );
    }
}
