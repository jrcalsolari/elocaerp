<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\FieldLicenseBillingEntry;
use App\Models\Tenant;
use App\Services\Field\FieldLicenseBillingFinancialService;
use App\Services\Field\FieldLicenseBillingFiscalService;
use App\Services\Field\FieldLicenseBillingPipelineService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldLicenseBillingController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isMaster(), 403);

        $month = $request->input('month', now()->format('Y-m'));

        $entries = FieldLicenseBillingEntry::query()
            ->whereDate('billing_month', Carbon::parse($month)->startOfMonth())
            ->orderByDesc('total_amount')
            ->limit(500)
            ->get();

        $tenantNames = Tenant::query()
            ->whereIn('id', $entries->pluck('tenant_id'))
            ->pluck('name', 'id');

        return Inertia::render('Platform/FieldBilling/Index', [
            'month' => $month,
            'unitPrice' => (float) config('field.license_unit_price', 0),
            'entries' => $entries->map(fn (FieldLicenseBillingEntry $entry) => [
                'id' => $entry->id,
                'tenant_id' => $entry->tenant_id,
                'tenant_name' => $tenantNames[$entry->tenant_id] ?? $entry->tenant_id,
                'active_licenses' => $entry->active_licenses,
                'license_cap' => $entry->license_cap,
                'unit_price' => $entry->unit_price,
                'total_amount' => $entry->total_amount,
                'status' => $entry->status,
                'tenant_financial_title_uuid' => $entry->tenant_financial_title_uuid,
                'tenant_fiscal_document_uuid' => $entry->tenant_fiscal_document_uuid,
                'issued_at' => $entry->issued_at?->toIso8601String(),
            ]),
            'totals' => [
                'licenses' => $entries->sum('active_licenses'),
                'amount' => round((float) $entries->sum('total_amount'), 2),
            ],
        ]);
    }

    public function issueFinancialTitle(
        Request $request,
        FieldLicenseBillingEntry $fieldLicenseBillingEntry,
        FieldLicenseBillingFinancialService $financial,
    ): RedirectResponse {
        abort_unless($request->user()?->isMaster(), 403);

        $financial->issueReceivableForEntry($fieldLicenseBillingEntry);

        return back()->with('success', 'Conta a receber gerada no tenant.');
    }

    public function issueNfse(
        Request $request,
        FieldLicenseBillingEntry $fieldLicenseBillingEntry,
        FieldLicenseBillingFiscalService $fiscal,
    ): RedirectResponse {
        abort_unless($request->user()?->isMaster(), 403);

        $fiscal->issueNfseForEntry($fieldLicenseBillingEntry);

        return back()->with('success', 'NFS-e (rascunho) gerada no tenant.');
    }

    public function processFull(
        Request $request,
        FieldLicenseBillingEntry $fieldLicenseBillingEntry,
        FieldLicenseBillingPipelineService $pipeline,
    ): RedirectResponse {
        abort_unless($request->user()?->isMaster(), 403);

        $pipeline->processEntry($fieldLicenseBillingEntry, true, true, false);

        return back()->with('success', 'Título e NFS-e (rascunho) gerados no tenant.');
    }

    public function emitNfse(
        Request $request,
        FieldLicenseBillingEntry $fieldLicenseBillingEntry,
        FieldLicenseBillingFiscalService $fiscal,
    ): RedirectResponse {
        abort_unless($request->user()?->isMaster(), 403);

        try {
            $fiscal->transmitNfseForEntry($fieldLicenseBillingEntry);
        } catch (\Throwable $exception) {
            return back()->with('error', 'Emissão NFS-e não concluída: '.$exception->getMessage());
        }

        return back()->with('success', 'Transmissão NFS-e iniciada/concluída no tenant.');
    }
}
