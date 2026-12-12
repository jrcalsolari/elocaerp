<?php

declare(strict_types=1);

namespace App\Services\Automation\Agents;

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Services\Automation\CatalogAgentFactsResolver;

final class CatalogAgentsExecutor
{
    public function __construct(
        private readonly CatalogAgentSweepSummaries $sweepSummaries,
        private readonly CatalogAgentFactsResolver $facts,
    ) {}

    /**
     * @return array{changed: bool, summary: string, steps: list<string>}
     */
    public function execute(
        Agent $agent,
        ?CommercialDocument $document,
        bool $dryRun = false,
        ?FinancialTitle $financialTitle = null,
        ?FiscalDocument $fiscalDocument = null,
    ): array {
        return match ($agent->catalog_key) {
            'expedidor' => $this->expedidor($agent, $document, $dryRun),
            'chamados-sem-responsavel' => $this->wrap('chamados-sem-responsavel', $document, null, null),
            'cobrador' => $this->wrap('cobrador', null, $financialTitle, null),
            'locacao-fim' => $this->wrap('locacao-fim', $document, null, null),
            'resumo-manha' => $this->wrap('resumo-manha', null, null, null, prefix: 'Resumo da manhã: '),
            'nota-rejeitada' => $this->wrap('nota-rejeitada', $document, null, $fiscalDocument),
            'retorno-vistoria' => $this->wrap('retorno-vistoria', $document, null, null),
            default => $this->resolveDefault($agent),
        };
    }

    /**
     * @return array{changed: bool, summary: string, steps: list<string>}
     */
    private function wrap(
        string $catalogKey,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
        string $prefix = '',
    ): array {
        $summary = $this->facts->resolve($catalogKey, $document, $financialTitle, $fiscalDocument)->summaryText;

        return [
            'changed' => false,
            'summary' => $prefix.$summary,
            'steps' => [],
        ];
    }

    /**
     * @return array{changed: bool, summary: string, steps: list<string>}
     */
    private function resolveDefault(Agent $agent): array
    {
        $key = (string) $agent->catalog_key;
        if (in_array($key, CatalogAgentSweepSummaries::DAILY_SWEEP_KEYS, true)) {
            $text = $this->sweepSummaries->summarize($key);

            return [
                'changed' => false,
                'summary' => "{$agent->name}: {$text}",
                'steps' => [],
            ];
        }

        return [
            'changed' => false,
            'summary' => "Agente {$agent->name}: nenhuma ação automática configurada.",
            'steps' => [],
        ];
    }

    /**
     * @return array{changed: bool, summary: string, steps: list<string>}
     */
    private function expedidor(Agent $agent, ?CommercialDocument $document, bool $dryRun): array
    {
        $result = $this->facts->resolve('expedidor', $document);

        $type = $document !== null ? $this->resolveDocumentType($document) : null;
        if ($document !== null && $type !== CommercialDocumentType::Rental) {
            return ['changed' => false, 'summary' => $result->summaryText, 'steps' => []];
        }

        if ($document === null) {
            return ['changed' => false, 'summary' => $result->summaryText, 'steps' => []];
        }

        $hasReservation = $document->children()
            ->where('type', CommercialDocumentType::Reservation->value)
            ->exists();

        if ($hasReservation) {
            return [
                'changed' => false,
                'summary' => $result->summaryText,
                'steps' => ['Reserva operacional encontrada.'],
            ];
        }

        if ($agent->autonomy === AgentAutonomy::Observe || $dryRun) {
            return [
                'changed' => false,
                'summary' => $result->summaryText,
                'steps' => ['(Simulação) Avisaria a expedição para reservar.'],
            ];
        }

        return [
            'changed' => false,
            'summary' => $result->summaryText.' — expedição notificada no diário.',
            'steps' => ['Reserva não encontrada; equipe de expedição deve agir.'],
        ];
    }

    private function resolveDocumentType(CommercialDocument $document): ?CommercialDocumentType
    {
        return $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);
    }
}
