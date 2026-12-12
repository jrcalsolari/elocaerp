<?php

namespace App\Ai\Capabilities\Audit;

use App\Ai\Capabilities\Audit\Checks\ClosedRentalWithEquipmentOutCheck;
use App\Ai\Capabilities\Audit\Checks\CompletedVisitWithoutReportCheck;
use App\Ai\Capabilities\Audit\Checks\InvoicedCycleWithoutTitleCheck;
use App\Ai\Capabilities\Audit\Checks\PaidTitleWithOpenSlipCheck;
use App\Ai\Capabilities\Audit\Checks\PartnerDuplicatesCheck;
use App\Ai\Capabilities\Audit\Checks\RejectedFiscalDocumentsCheck;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\Commercial\MaintenanceDuringRentalProbe;
use App\Ai\Capabilities\Probes\Commercial\RentalAdjustmentDueProbe;
use App\Ai\Capabilities\Probes\Commercial\UnbilledRentalCyclesProbe;
use App\Ai\Capabilities\Probes\Commercial\UnchargedContractPenaltiesProbe;
use App\Ai\Capabilities\Probes\Field\FieldSlaBreachProbe;
use App\Ai\Capabilities\Probes\Field\OverdueFieldVisitsProbe;
use App\Ai\Capabilities\Probes\Financial\DuplicatePayablesProbe;
use App\Ai\Capabilities\Probes\Financial\UnclassifiedTitlesProbe;
use App\Ai\Capabilities\Probes\Fiscal\StuckFiscalDocumentsProbe;
use App\Ai\Capabilities\Probes\Operation\LongOpenMaintenancesProbe;
use App\Ai\Capabilities\Probes\Operation\UnbilledServiceOrdersProbe;
use App\Ai\Capabilities\Probes\Partners\DuplicatePartnersProbe;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Capabilities\Probes\Products\NegativeStockProbe;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Catálogo de verificações da ferramenta "Auditar": regras próprias + probes reaproveitados com gravidade e correção.
 */
class AuditCheckRegistry
{
    /** @var list<class-string<AuditCheck>> */
    private const CHECKS = [
        ClosedRentalWithEquipmentOutCheck::class,
        RejectedFiscalDocumentsCheck::class,
        PartnerDuplicatesCheck::class,
        PaidTitleWithOpenSlipCheck::class,
        InvoicedCycleWithoutTitleCheck::class,
        CompletedVisitWithoutReportCheck::class,
    ];

    /**
     * Regras próprias que valem para a empresa toda (Cockpit).
     *
     * @var list<class-string<AuditCheck>>
     */
    private const OVERVIEW_CHECKS = [
        ClosedRentalWithEquipmentOutCheck::class,
        RejectedFiscalDocumentsCheck::class,
        PaidTitleWithOpenSlipCheck::class,
        InvoicedCycleWithoutTitleCheck::class,
        CompletedVisitWithoutReportCheck::class,
    ];

    /**
     * @return list<AuditCheck>
     */
    public function all(): array
    {
        return [
            new ProbeAuditCheck(app(UnbilledRentalCyclesProbe::class), 'high', ['tool' => 'BillRentalCycleTool', 'label' => 'Faturar o ciclo pendente']),
            new ProbeAuditCheck(app(RentalAdjustmentDueProbe::class), 'medium', ['tool' => 'ApplyRentalAdjustmentTool', 'label' => 'Aplicar o reajuste do contrato']),
            new ProbeAuditCheck(app(UnchargedContractPenaltiesProbe::class), 'high', ['tool' => 'ChargeContractPenaltyTool', 'label' => 'Cobrar multa ou diferença do contrato']),
            new ProbeAuditCheck(app(UnbilledServiceOrdersProbe::class), 'high'),
            new ProbeAuditCheck(app(DuplicatePayablesProbe::class), 'high'),
            new ProbeAuditCheck(app(UnclassifiedTitlesProbe::class), 'medium', ['tool' => 'UpdateFinancialTitleTool', 'label' => 'Classificar no plano de contas']),
            new ProbeAuditCheck(app(NegativeStockProbe::class), 'high'),
            new ProbeAuditCheck(app(DuplicatePartnersProbe::class), 'low'),
            new ProbeAuditCheck(app(MaintenanceDuringRentalProbe::class), 'medium'),
            new ProbeAuditCheck(app(StuckFiscalDocumentsProbe::class), 'medium'),
            new ProbeAuditCheck(app(FieldSlaBreachProbe::class), 'high'),
            new ProbeAuditCheck(app(OverdueFieldVisitsProbe::class), 'medium'),
            new ProbeAuditCheck(app(LongOpenMaintenancesProbe::class), 'medium'),
            ...array_map(fn (string $class) => app($class), self::CHECKS),
        ];
    }

    /**
     * @return list<AuditCheck>
     */
    public function applicable(CapabilityScope $scope): array
    {
        if ($scope->isOverview()) {
            return array_values(array_filter($this->all(), fn (AuditCheck $check) => $check instanceof ProbeAuditCheck
                ? in_array($check->probe()::class, ProbeRegistry::OVERVIEW_PROBES, true)
                : in_array($check::class, self::OVERVIEW_CHECKS, true)));
        }

        return array_values(array_filter($this->all(), fn (AuditCheck $check) => $check->supports($scope)));
    }

    public function find(string $key): ?AuditCheck
    {
        foreach ($this->all() as $check) {
            if ($check->key() === $key) {
                return $check;
            }
        }

        return null;
    }

    /**
     * Correção disponível para um probe/verificação, se o usuário puder executá-la (usado nos botões "Preparar correção").
     *
     * @return array{check_key: string, label: string}|null
     */
    public function correctionFor(string $key, User $user): ?array
    {
        $check = $this->find($key);
        $correction = $check instanceof ProbeAuditCheck ? $check->correction() : null;

        if ($correction === null || ! AuditCorrections::allowed($user, $correction['tool'])) {
            return null;
        }

        return ['check_key' => $key, 'label' => $correction['label']];
    }

    /**
     * Tools de correção possíveis no escopo (das verificações aplicáveis).
     *
     * @return list<string>
     */
    public function correctionToolsFor(CapabilityScope $scope): array
    {
        $tools = [];

        foreach ($this->applicable($scope) as $check) {
            if ($check instanceof ProbeAuditCheck && $check->correction() !== null) {
                $tools[] = $check->correction()['tool'];
            }
        }

        if ($scope->hasRecord('partner')) {
            $tools[] = 'MergePartnersTool';
        }

        foreach ($this->applicable($scope) as $check) {
            if ($check instanceof RejectedFiscalDocumentsCheck) {
                $tools[] = 'ProposeRetransmitFiscalDocumentTool';
            }
        }

        return array_values(array_unique($tools));
    }

    /**
     * @return array{checks: list<array<string, mixed>>, skipped_without_permission: list<string>, failed_to_run: list<string>}
     */
    public function run(User $user, CapabilityScope $scope, ?string $onlyCheck = null): array
    {
        $ttl = (int) config('ai_capabilities.probe_cache_seconds', 60);
        $cacheKey = implode(':', [
            'copilot-audit',
            tenancy()->initialized ? (string) tenant('id') : 'central',
            $user->id,
            md5(json_encode([$scope->agentKey, $scope->documentType, $scope->titleDirection, $scope->record, $onlyCheck])),
        ]);

        $compute = fn () => $this->execute($user, $scope, $onlyCheck);

        return $ttl > 0 ? Cache::remember($cacheKey, $ttl, $compute) : $compute();
    }

    /**
     * @return array{checks: list<array<string, mixed>>, skipped_without_permission: list<string>, failed_to_run: list<string>}
     */
    private function execute(User $user, CapabilityScope $scope, ?string $onlyCheck): array
    {
        $checks = [];
        $skipped = [];
        $failed = [];

        foreach ($this->applicable($scope) as $check) {
            if ($onlyCheck !== null && $check->key() !== $onlyCheck) {
                continue;
            }

            if (! $user->can($check->permission())) {
                $skipped[] = $check->label();

                continue;
            }

            try {
                $checks[] = $check->run($scope)->toArray();
            } catch (Throwable $exception) {
                report($exception);
                $failed[] = $check->label();
            }
        }

        return ['checks' => $checks, 'skipped_without_permission' => $skipped, 'failed_to_run' => $failed];
    }
}
