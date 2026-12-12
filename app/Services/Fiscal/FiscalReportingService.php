<?php

namespace App\Services\Fiscal;

use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use Illuminate\Support\Collection;

/**
 * Relatórios acessórios — SPED, Reinf, retenções 6190 (Etapa 11).
 */
class FiscalReportingService
{
    /**
     * @return array<string, mixed>
     */
    public function withholdingReport(?string $from = null, ?string $until = null): array
    {
        $query = FiscalDocument::query()->where('withholding_amount', '>', 0);

        if ($from) {
            $query->whereDate('competence_date', '>=', $from);
        }
        if ($until) {
            $query->whereDate('competence_date', '<=', $until);
        }

        $documents = $query->with('partner')->get();

        $lines = $documents->flatMap(function (FiscalDocument $document) {
            $withholdings = $document->withholdings['lines'] ?? [];

            return collect($withholdings)->map(fn ($line) => [
                'fiscal_document_id' => $document->id,
                'document_number' => $document->number,
                'invoice_number' => $document->number,
                'partner' => $document->partner?->name,
                'revenue_code' => $line['revenue_code'] ?? null,
                'base' => $line['base'] ?? 0,
                'amount' => $line['amount'] ?? 0,
                'rates' => $line['rates'] ?? [],
            ]);
        });

        return [
            'period' => ['from' => $from, 'until' => $until],
            'total_withheld' => round($lines->sum('amount'), 2),
            'lines' => $lines->values()->all(),
            'by_revenue_code' => $lines->groupBy('revenue_code')->map(fn (Collection $group) => [
                'count' => $group->count(),
                'total' => round($group->sum('amount'), 2),
            ])->all(),
            'stub' => false,
        ];
    }

    /**
     * Stub SPED — estrutura para exportação futura.
     *
     * @return array<string, mixed>
     */
    public function spedContributionsStub(?string $competence = null): array
    {
        $titles = FinancialTitle::query()
            ->where('type', 'receivable')
            ->when($competence, fn ($q) => $q->whereMonth('issue_date', date('m', strtotime($competence)))
                ->whereYear('issue_date', date('Y', strtotime($competence))))
            ->with('fiscalDocument')
            ->get();

        return [
            'regime' => 'cumulativo',
            'competence' => $competence ?? now()->format('Y-m'),
            'records' => $titles->map(fn (FinancialTitle $title) => [
                'description' => $title->description,
                'gross' => $title->gross_amount ?? $title->amount,
                'pis' => $title->fiscalDocument?->tax_snapshot['legacy']['pis']['amount'] ?? 0,
                'cofins' => $title->fiscalDocument?->tax_snapshot['legacy']['cofins']['amount'] ?? 0,
            ])->all(),
            'stub' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ivaCreditReport(?string $from = null, ?string $until = null): array
    {
        return [
            'period' => ['from' => $from, 'until' => $until],
            'credits' => [],
            'note' => 'Locação cumulativa não gera crédito PIS/COFINS (RN-FAT-29).',
            'stub' => true,
        ];
    }
}
