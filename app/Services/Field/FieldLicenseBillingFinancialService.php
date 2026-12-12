<?php

namespace App\Services\Field;

use App\Enums\FinancialTitleType;
use App\Models\FieldLicenseBillingEntry;
use App\Models\FinancialTitle;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FieldLicenseBillingFinancialService
{
    public function issueReceivableForEntry(FieldLicenseBillingEntry $entry): ?string
    {
        return DB::connection('central')->transaction(function () use ($entry) {
            $locked = FieldLicenseBillingEntry::query()->lockForUpdate()->find($entry->id);

            if ($locked === null) {
                return null;
            }

            if ($locked->tenant_financial_title_uuid) {
                return $locked->tenant_financial_title_uuid;
            }

            if ((float) $locked->total_amount <= 0 || $locked->status === 'waived') {
                return null;
            }

            $tenant = Tenant::query()->find($locked->tenant_id);
            if ($tenant === null || ! $tenant->isProvisionReady()) {
                throw new \InvalidArgumentException('Tenant indisponível para gerar título financeiro.');
            }

            $billingMonth = Carbon::parse($locked->billing_month)->startOfMonth();
            $dueDays = max(1, (int) config('field.license_billing_due_days', 10));
            $dueDate = $billingMonth->copy()->endOfMonth()->addDays($dueDays);

            $description = sprintf(
                'Licenças Field Service — %s (%d ativa(s) × R$ %s)',
                $billingMonth->format('m/Y'),
                $locked->active_licenses,
                number_format((float) $locked->unit_price, 2, ',', '.'),
            );

            $titleUuid = null;

            $tenant->run(function () use ($locked, $description, $billingMonth, $dueDate, &$titleUuid) {
                $title = FinancialTitle::query()->create([
                    'type' => FinancialTitleType::Receivable->value,
                    'status' => 'open',
                    'description' => $description,
                    'amount' => $locked->total_amount,
                    'issue_date' => now()->toDateString(),
                    'competence_date' => $billingMonth->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'notes' => 'field_license_billing_entry:'.$locked->id,
                ]);

                $titleUuid = $title->uuid;
            });

            $locked->update([
                'tenant_financial_title_uuid' => $titleUuid,
                'status' => 'invoiced',
            ]);

            return $titleUuid;
        });
    }

    /**
     * @return array{issued: int, skipped: int}
     */
    public function issueForBillingMonth(Carbon $month): array
    {
        $billingMonth = $month->copy()->startOfMonth()->toDateString();
        $issued = 0;
        $skipped = 0;

        FieldLicenseBillingEntry::query()
            ->whereDate('billing_month', $billingMonth)
            ->where('status', 'pending')
            ->whereNull('tenant_financial_title_uuid')
            ->orderBy('tenant_id')
            ->each(function (FieldLicenseBillingEntry $entry) use (&$issued, &$skipped) {
                if ((float) $entry->total_amount <= 0) {
                    $skipped++;

                    return;
                }

                $this->issueReceivableForEntry($entry);
                $issued++;
            });

        return ['issued' => $issued, 'skipped' => $skipped];
    }
}
