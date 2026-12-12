<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Ai\Capabilities\CapabilityScope;
use App\Models\Agent;
use App\Support\Automation\FlowGraphAgentUsage;
use Illuminate\Support\Str;

/**
 * Procura, de forma determinística, os agentes da Central que já resolvem um pedido do copiloto
 * (reaproveitar antes de criar): verificação de origem, módulo da tela e palavras do pedido.
 */
final class AgentCompatibilityMatcher
{
    /**
     * Verificação do copiloto → cargos de catálogo que tratam exatamente esse problema.
     *
     * @var array<string, list<string>>
     */
    private const PROBE_CATALOG_HINTS = [
        'commercial.rentals_ending' => ['locacao-fim'],
        'commercial.rental_adjustment_due' => ['locacao-fim'],
        'commercial.uncharged_contract_penalties' => ['cobrador', 'locacao-fim'],
        'commercial.stale_quotations' => ['orcamento-sem-retorno'],
        'commercial.reservation_shortage' => ['reserva-sem-movimento'],
        'financial.overdue_titles' => ['cobrador'],
        'financial.late_receipts_without_interest' => ['cobrador'],
        'financial.overdue_bank_slips' => ['cobrador'],
        'fiscal.rejected_documents' => ['nota-rejeitada'],
        'audit.rejected_fiscal_documents' => ['nota-rejeitada'],
        'fiscal.stuck_documents' => ['nota-rascunho-antiga'],
        'field.overdue_visits' => ['os-campo-pendente'],
        'field.sla_breach' => ['os-campo-pendente'],
        'stock.negative_balances' => ['estoque-minimo'],
        'partners.duplicate_names' => ['parceiro-incompleto'],
        'audit.partner_duplicates' => ['parceiro-incompleto'],
    ];

    /**
     * Tela de origem → cargos de catálogo que cuidam do mesmo assunto.
     *
     * @var array<string, list<string>>
     */
    private const SCREEN_CATALOG_HINTS = [
        'field-visits' => ['os-campo-pendente'],
        'field-pendings' => ['os-campo-pendente'],
        'bank-slips' => ['cobrador', 'receber-sem-baixa'],
        'financial-titles-receivable' => ['cobrador', 'receber-sem-baixa'],
        'financial-titles-payable' => ['pagar-vencendo'],
        'fiscal-documents' => ['nota-rejeitada', 'nota-rascunho-antiga'],
        'billing-cycles' => ['locacao-sem-nf'],
        'stock-balances' => ['estoque-minimo'],
        'stock-transfers' => ['transferencia-pendente'],
    ];

    /**
     * Domínio da tela → grupos de cargos da Central.
     *
     * @var array<string, list<string>>
     */
    private const DOMAIN_MODULES = [
        CapabilityScope::DOMAIN_COMMERCIAL => ['comercial', 'operacao'],
        CapabilityScope::DOMAIN_FINANCIAL => ['financeiro'],
        CapabilityScope::DOMAIN_FISCAL => ['fiscal'],
        CapabilityScope::DOMAIN_FIELD => ['atendimento', 'operacao'],
        CapabilityScope::DOMAIN_OPERATION => ['operacao', 'fiscal', 'financeiro'],
        CapabilityScope::DOMAIN_STOCK => ['estoque'],
        CapabilityScope::DOMAIN_PRODUCTS => ['estoque', 'cadastros'],
        CapabilityScope::DOMAIN_PARTNERS => ['cadastros', 'comercial'],
    ];

    private const MIN_SCORE = 5;

    private const STEM_LENGTH = 5;

    private const STOPWORDS = ['para', 'como', 'quando', 'sempre', 'todos', 'todas', 'esse', 'essa', 'este', 'esta', 'isso', 'pelo', 'pela',
        'nunca', 'deixe', 'acontecer', 'agente', 'quero', 'agora', 'resumo', 'resumir', 'revisar', 'todo', 'cada', 'sobre', 'quais', 'qual'];

    /**
     * @return list<array{agent_id: string, name: string, catalog_key: ?string, module: ?string, enabled: bool, score: int,
     *     reasons: list<string>, flows: list<array{id: string, name: string, enabled: bool}>}>
     */
    public function match(CapabilityScope $scope, string $request, ?string $probeRef = null, int $limit = 5): array
    {
        $hints = $probeRef !== null ? (self::PROBE_CATALOG_HINTS[$probeRef] ?? []) : [];
        $screenHints = self::SCREEN_CATALOG_HINTS[$scope->agentKey] ?? [];
        $modules = $scope->isOverview() ? [] : (self::DOMAIN_MODULES[$scope->domain] ?? []);
        $words = $this->words($request);
        $flowsByAgent = FlowGraphAgentUsage::indexByAgent();

        return Agent::query()
            ->get(['id', 'name', 'instructions', 'catalog_key', 'catalog_module', 'enabled'])
            ->map(function (Agent $agent) use ($hints, $screenHints, $modules, $words, $flowsByAgent) {
                $score = 0;
                $reasons = [];

                if ($agent->catalog_key !== null && in_array($agent->catalog_key, $hints, true)) {
                    $score += 10;
                    $reasons[] = 'Cargo da Central feito para este tipo de problema.';
                }

                if ($agent->catalog_key !== null && in_array($agent->catalog_key, $screenHints, true)) {
                    $score += 4;
                    $reasons[] = 'Cuida do mesmo assunto desta tela.';
                }

                if ($agent->catalog_module !== null && in_array($agent->catalog_module, $modules, true)) {
                    $score += 2;
                    $reasons[] = 'Atua no mesmo módulo desta tela.';
                }

                $haystack = $this->words($agent->name.' '.$agent->instructions);
                $shared = array_values(array_intersect($words, $haystack));

                if ($shared !== []) {
                    $score += min(6, count($shared) * 2);
                    $reasons[] = 'Instruções falam de: '.implode(', ', array_slice($shared, 0, 4)).'.';
                }

                $flows = array_map(fn (array $flow) => [
                    'id' => $flow['id'],
                    'name' => $flow['name'],
                    'enabled' => $flow['enabled'],
                ], $flowsByAgent[$agent->id] ?? []);

                return [
                    'agent_id' => (string) $agent->id,
                    'name' => (string) $agent->name,
                    'catalog_key' => $agent->catalog_key,
                    'module' => $agent->catalog_module,
                    'enabled' => (bool) $agent->enabled,
                    'score' => $score,
                    'reasons' => $reasons,
                    'flows' => $flows,
                ];
            })
            ->filter(fn (array $candidate) => $candidate['score'] >= self::MIN_SCORE)
            ->sortByDesc('score')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Radicais das palavras relevantes (5 primeiras letras): "atrasadas" e "atraso" viram "atras".
     *
     * @return list<string>
     */
    private function words(string $text): array
    {
        $normalized = Str::of($text)->lower()->ascii()->replaceMatches('/[^a-z0-9 ]+/', ' ')->toString();

        return array_values(array_unique(array_map(
            fn (string $word) => mb_substr($word, 0, self::STEM_LENGTH),
            array_filter(
                explode(' ', $normalized),
                fn (string $word) => mb_strlen($word) >= 4 && ! in_array($word, self::STOPWORDS, true),
            ),
        )));
    }
}
