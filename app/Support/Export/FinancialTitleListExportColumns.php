<?php

namespace App\Support\Export;

use App\Models\FinancialTitle;
use App\Reports\Support\ReportColumnComposer;
use App\Support\Tql\FinancialTitleTqlFields;

final class FinancialTitleListExportColumns
{
    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public static function definitions(): array
    {
        return ReportColumnComposer::financialTitleColumns();
    }

    /**
     * @param  list<string>  $selectedKeys
     * @return array<string, string>
     */
    public static function mapRow(FinancialTitle $title, array $selectedKeys): array
    {
        $labels = FinancialTitleTqlFields::labels();
        $partner = $title->partner;
        $commercial = $title->commercialDocument;
        $fiscal = $title->fiscalDocument;

        $full = [
            'description' => (string) ($title->description ?? ''),
            'partner' => (string) ($partner?->name ?? ''),
            'type' => $title->type?->label() ?? (string) $title->type,
            'status' => (string) ($title->status ?? ''),
            'amount' => number_format((float) $title->amount, 2, ',', '.'),
            'paid_amount' => number_format((float) $title->paid_amount, 2, ',', '.'),
            'balance' => number_format((float) $title->amount - (float) $title->paid_amount, 2, ',', '.'),
            'due_date' => $title->due_date?->format('d/m/Y') ?? '',
            'issue_date' => $title->issue_date?->format('d/m/Y') ?? '',
            'competence_date' => $title->competence_date?->format('d/m/Y') ?? '',
            'installment' => (string) ($title->installment ?? ''),
            'installments_total' => (string) ($title->installments_total ?? ''),
            'chart_of_account' => (string) ($title->chartOfAccount?->name ?? ''),
            'payment_method' => (string) ($title->paymentMethod?->name ?? ''),
            'commercial_document' => (string) ($commercial?->number ?? ''),
            'document_number' => (string) ($title->uuid ?? ''),
            'doc_commercial_number' => (string) ($commercial?->number ?? ''),
            'doc_commercial_total' => $commercial?->total !== null
                ? number_format((float) $commercial->total, 2, ',', '.')
                : '',
            'fiscal_number' => (string) ($fiscal?->number ?? ''),
            'partner_document' => (string) ($partner?->document ?? ''),
            'partner_email' => (string) ($partner?->email ?? ''),
            'partner_phone' => (string) ($partner?->phone ?? ''),
            'competence_date' => $title->competence_date?->format('d/m/Y') ?? '',
            'cost_center' => (string) ($title->costCenter?->name ?? ''),
            'notes' => (string) ($title->notes ?? ''),
            'gross_amount' => number_format((float) ($title->gross_amount ?? 0), 2, ',', '.'),
            'withholding_amount' => number_format((float) ($title->withholding_amount ?? 0), 2, ',', '.'),
            'interest_amount' => number_format((float) ($title->interest_amount ?? 0), 2, ',', '.'),
            'discount_amount' => number_format((float) ($title->discount_amount ?? 0), 2, ',', '.'),
            'created_at' => $title->created_at?->format('d/m/Y H:i') ?? '',
        ];

        foreach (array_keys($labels) as $key) {
            if (! isset($full[$key])) {
                $full[$key] = match ($key) {
                    'partner' => (string) ($partner?->name ?? ''),
                    'commercial_document' => (string) ($commercial?->number ?? ''),
                    'chart_of_account' => (string) ($title->chartOfAccount?->name ?? ''),
                    'payment_method' => (string) ($title->paymentMethod?->name ?? ''),
                    'amount', 'paid_amount' => number_format((float) $title->getAttribute($key), 2, ',', '.'),
                    'due_date', 'issue_date', 'competence_date', 'created_at' => $title->getAttribute($key)?->format(
                        $key === 'created_at' ? 'd/m/Y H:i' : 'd/m/Y',
                    ) ?? '',
                    default => (string) ($title->getAttribute($key) ?? ''),
                };
            }
        }

        if ($partner !== null) {
            $partnerKeys = array_column(PartnerListExportColumns::definitions(), 'key');
            $partnerRow = PartnerListExportColumns::mapRow($partner, $partnerKeys);
            foreach ($partnerRow as $key => $value) {
                $full['partner_'.$key] = $value;
            }
        }

        $row = [];
        foreach ($selectedKeys as $key) {
            $row[$key] = $full[$key] ?? '';
        }

        return $row;
    }
}
