<?php

namespace App\Support\Fiscal;

use App\Models\BillingCycle;
use Illuminate\Database\Eloquent\Builder;

final class BillingCycleListQuery
{
    public static function base(): Builder
    {
        return BillingCycle::query()
            ->select('billing_cycles.*')
            ->join('commercial_documents', 'billing_cycles.commercial_document_id', '=', 'commercial_documents.id')
            ->with([
                'document:id,number,type,status,branch_id,sales_channel_id,warehouse_id,start_date,end_date,issue_date,total,metadata',
                'document.branch:id,name',
                'document.salesChannel:id,name',
                'document.parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name'),
                'financialTitle',
                'financialTitle.fiscalDocument:id,type,number,status',
            ]);
    }

    /**
     * @return list<string>
     */
    public static function sortableColumns(): array
    {
        return [
            'cycle_number',
            'commercial_document_id',
            'period_start',
            'period_end',
            'due_date',
            'amount',
            'status',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * @return list<string>
     */
    public static function searchColumns(): array
    {
        return ['cycle_number'];
    }
}
