<?php

namespace App\Services\Partner;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PartnerInsightService
{
    /**
     * @return array<string, mixed>
     */
    public function forPartner(Partner|string $partner): array
    {
        $partnerId = $partner instanceof Partner ? $partner->id : $partner;
        $partnerModel = $partner instanceof Partner ? $partner : Partner::query()->findOrFail($partnerId);

        return [
            'partner_id' => $partnerModel->id,
            'partner_name' => $partnerModel->name,
            'commercial_documents' => $this->commercialDocuments($partnerModel->id),
            'financial_titles' => $this->financialTitles($partnerModel->id),
            'fiscal_documents' => $this->fiscalDocuments($partnerModel->id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function commercialDocuments(string $partnerId): array
    {
        $documentIds = CommercialDocumentParty::query()
            ->where('partner_id', $partnerId)
            ->pluck('commercial_document_id');

        $base = CommercialDocument::query()->whereIn('id', $documentIds);

        $byType = [];

        foreach (CommercialDocumentType::cases() as $type) {
            $query = (clone $base)->where('type', $type->value);
            $byType[$type->value] = [
                'label' => $type->label(),
                'count' => (clone $query)->count(),
                'total' => (float) (clone $query)->sum('total'),
            ];
        }

        return [
            'total_count' => (clone $base)->count(),
            'total_amount' => (float) (clone $base)->sum('total'),
            'by_type' => $byType,
            'rentals_count' => $byType[CommercialDocumentType::Rental->value]['count'] ?? 0,
            'rentals_total' => $byType[CommercialDocumentType::Rental->value]['total'] ?? 0,
            'purchases_count' => $byType[CommercialDocumentType::PurchaseOrder->value]['count'] ?? 0,
            'purchases_total' => $byType[CommercialDocumentType::PurchaseOrder->value]['total'] ?? 0,
            'quotations_count' => $byType[CommercialDocumentType::Quotation->value]['count'] ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function financialTitles(string $partnerId): array
    {
        $base = FinancialTitle::query()->where('partner_id', $partnerId);

        $receivable = (clone $base)->where('type', FinancialTitleType::Receivable->value);
        $payable = (clone $base)->where('type', FinancialTitleType::Payable->value);
        $today = now()->toDateString();
        $balance = FinancialTitle::outstandingBalanceSql();

        $overdue = function (Builder $query) use ($today, $balance): array {
            $open = (clone $query)
                ->where('due_date', '<', $today)
                ->whereIn('status', ['open', 'partial']);

            return [
                'count' => (clone $open)->count(),
                'total' => round((float) (clone $open)->sum(DB::raw($balance)), 2),
            ];
        };

        $receivableOverdue = $overdue($receivable);
        $payableOverdue = $overdue($payable);

        return [
            'receivable' => [
                'count' => (clone $receivable)->count(),
                'total' => (float) (clone $receivable)->sum('amount'),
                'overdue_count' => $receivableOverdue['count'],
                'overdue_total' => $receivableOverdue['total'],
            ],
            'payable' => [
                'count' => (clone $payable)->count(),
                'total' => (float) (clone $payable)->sum('amount'),
                'overdue_count' => $payableOverdue['count'],
                'overdue_total' => $payableOverdue['total'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fiscalDocuments(string $partnerId): array
    {
        $query = FiscalDocument::query()->where('partner_id', $partnerId);

        return [
            'count' => (clone $query)->count(),
            'total' => (float) (clone $query)->sum(DB::raw('COALESCE(total, 0)')),
        ];
    }
}
