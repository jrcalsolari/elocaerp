<?php

namespace App\Services\Field;

use App\Models\FieldLicenseBillingEntry;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FieldLicenseBillingService
{
    public function __construct(
        private readonly FieldLicenseSnapshotService $snapshots,
    ) {}

    /**
     * @return array{created: int, skipped: int, total_amount: float}
     */
    public function issueForMonth(CarbonInterface $month, bool $dryRun = false): array
    {
        $billingMonth = $month->copy()->startOfMonth()->toDateString();
        $isCurrentMonth = $billingMonth === now()->startOfMonth()->toDateString();
        $unitPrice = (float) config('field.license_unit_price', 0);

        $created = 0;
        $skipped = 0;
        $totalAmount = 0.0;

        Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($billingMonth, $isCurrentMonth, $unitPrice, $dryRun, &$created, &$skipped, &$totalAmount) {
            if (! $tenant->isProvisionReady()) {
                return;
            }

            $exists = FieldLicenseBillingEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereDate('billing_month', $billingMonth)
                ->exists();

            if ($exists) {
                $skipped++;

                return;
            }

            if (! $isCurrentMonth) {
                // Não existe snapshot histórico de licenças ativas por mês — faturar um mês
                // passado/futuro usaria a contagem de HOJE, cobrando o valor errado. Não há
                // como recuperar a contagem real daquele mês, então é melhor deixar de faturar
                // (visível em "ignorado(s)" + log) do que gerar um lançamento com valor incorreto.
                Log::warning('field.license_billing.backfill_without_historical_snapshot', [
                    'tenant_id' => $tenant->getKey(),
                    'billing_month' => $billingMonth,
                ]);
                $skipped++;

                return;
            }

            $active = $tenant->field_license_active_snapshot;
            if ($active === null || $tenant->field_license_snapshot_at === null) {
                $active = $this->snapshots->refreshTenant($tenant);
                $tenant = $tenant->fresh();
            }

            $active = (int) ($active ?? 0);
            if ($active === 0 && $tenant->field_max_technician_licenses === null) {
                $skipped++;

                return;
            }

            $amount = round($active * $unitPrice, 2);
            $totalAmount += $amount;

            if ($dryRun) {
                $created++;

                return;
            }

            DB::connection('central')->transaction(function () use ($tenant, $billingMonth, $active, $unitPrice, $amount) {
                FieldLicenseBillingEntry::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'billing_month' => $billingMonth,
                    'active_licenses' => $active,
                    'license_cap' => $tenant->field_max_technician_licenses,
                    'unit_price' => $unitPrice,
                    'total_amount' => $amount,
                    'status' => $amount > 0 ? 'pending' : 'waived',
                    'issued_at' => now(),
                ]);
            });

            $created++;
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
            'total_amount' => $totalAmount,
        ];
    }
}
