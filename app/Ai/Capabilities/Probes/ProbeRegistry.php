<?php

namespace App\Ai\Capabilities\Probes;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\Commercial\BlockedBillingCyclesProbe;
use App\Ai\Capabilities\Probes\Commercial\CustomerOverdueElsewhereProbe;
use App\Ai\Capabilities\Probes\Commercial\DocumentMarginProbe;
use App\Ai\Capabilities\Probes\Commercial\ExcessiveDiscountProbe;
use App\Ai\Capabilities\Probes\Commercial\MaintenanceDuringRentalProbe;
use App\Ai\Capabilities\Probes\Commercial\RentalAdjustmentDueProbe;
use App\Ai\Capabilities\Probes\Commercial\RentalsEndingProbe;
use App\Ai\Capabilities\Probes\Commercial\ReservationShortageProbe;
use App\Ai\Capabilities\Probes\Commercial\StaleQuotationsProbe;
use App\Ai\Capabilities\Probes\Commercial\UnbilledRentalCyclesProbe;
use App\Ai\Capabilities\Probes\Commercial\UnchargedContractPenaltiesProbe;
use App\Ai\Capabilities\Probes\Field\FieldSlaBreachProbe;
use App\Ai\Capabilities\Probes\Field\OverdueFieldVisitsProbe;
use App\Ai\Capabilities\Probes\Field\PendingFieldExpensesProbe;
use App\Ai\Capabilities\Probes\Financial\DuplicatePayablesProbe;
use App\Ai\Capabilities\Probes\Financial\LateReceiptsWithoutInterestProbe;
use App\Ai\Capabilities\Probes\Financial\OverdueBankSlipsProbe;
use App\Ai\Capabilities\Probes\Financial\OverdueTitlesProbe;
use App\Ai\Capabilities\Probes\Financial\UnclassifiedTitlesProbe;
use App\Ai\Capabilities\Probes\Fiscal\RejectedFiscalDocumentsProbe;
use App\Ai\Capabilities\Probes\Fiscal\StuckFiscalDocumentsProbe;
use App\Ai\Capabilities\Probes\Operation\LongOpenMaintenancesProbe;
use App\Ai\Capabilities\Probes\Operation\OverdueMaintenancesProbe;
use App\Ai\Capabilities\Probes\Operation\UnbilledServiceOrdersProbe;
use App\Ai\Capabilities\Probes\Partners\DuplicatePartnersProbe;
use App\Ai\Capabilities\Probes\Partners\InactiveCustomersProbe;
use App\Ai\Capabilities\Probes\Products\IdleRentalAssetsProbe;
use App\Ai\Capabilities\Probes\Products\NegativeStockProbe;
use App\Ai\Capabilities\Probes\Products\PriceBelowCostProbe;
use App\Ai\Capabilities\Probes\Products\PurchaseAboveHistoryProbe;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Catálogo e execução dos probes determinísticos das capacidades do copiloto.
 */
class ProbeRegistry
{
    /** @var list<class-string<CapabilityProbe>> */
    private const PROBES = [
        UnbilledRentalCyclesProbe::class,
        BlockedBillingCyclesProbe::class,
        RentalAdjustmentDueProbe::class,
        UnchargedContractPenaltiesProbe::class,
        CustomerOverdueElsewhereProbe::class,
        DocumentMarginProbe::class,
        StaleQuotationsProbe::class,
        RentalsEndingProbe::class,
        ReservationShortageProbe::class,
        OverdueTitlesProbe::class,
        DuplicatePayablesProbe::class,
        UnclassifiedTitlesProbe::class,
        LateReceiptsWithoutInterestProbe::class,
        DuplicatePartnersProbe::class,
        InactiveCustomersProbe::class,
        NegativeStockProbe::class,
        PriceBelowCostProbe::class,
        IdleRentalAssetsProbe::class,
        MaintenanceDuringRentalProbe::class,
        UnbilledServiceOrdersProbe::class,
        PurchaseAboveHistoryProbe::class,
        ExcessiveDiscountProbe::class,
        RejectedFiscalDocumentsProbe::class,
        StuckFiscalDocumentsProbe::class,
        OverdueBankSlipsProbe::class,
        OverdueFieldVisitsProbe::class,
        FieldSlaBreachProbe::class,
        PendingFieldExpensesProbe::class,
        LongOpenMaintenancesProbe::class,
        OverdueMaintenancesProbe::class,
    ];

    /**
     * Probes de carteira que fazem sentido na visão geral do Cockpit (sem registro aberto).
     * Ficam de fora os de cadastro (duplicidade, preço, desconto), que só ajudam na própria tela.
     *
     * @var list<class-string<CapabilityProbe>>
     */
    public const OVERVIEW_PROBES = [
        UnbilledRentalCyclesProbe::class,
        BlockedBillingCyclesProbe::class,
        RentalAdjustmentDueProbe::class,
        UnchargedContractPenaltiesProbe::class,
        StaleQuotationsProbe::class,
        RentalsEndingProbe::class,
        ReservationShortageProbe::class,
        OverdueTitlesProbe::class,
        DuplicatePayablesProbe::class,
        LateReceiptsWithoutInterestProbe::class,
        NegativeStockProbe::class,
        IdleRentalAssetsProbe::class,
        MaintenanceDuringRentalProbe::class,
        UnbilledServiceOrdersProbe::class,
        RejectedFiscalDocumentsProbe::class,
        StuckFiscalDocumentsProbe::class,
        OverdueBankSlipsProbe::class,
        OverdueFieldVisitsProbe::class,
        FieldSlaBreachProbe::class,
        PendingFieldExpensesProbe::class,
        LongOpenMaintenancesProbe::class,
        OverdueMaintenancesProbe::class,
    ];

    /**
     * Todos os probes do catálogo, independente da tela (usado pelos agentes da Central).
     *
     * @return list<CapabilityProbe>
     */
    public function all(): array
    {
        return array_map(fn (string $class) => app($class), self::PROBES);
    }

    public function find(string $key): ?CapabilityProbe
    {
        foreach (self::PROBES as $class) {
            $probe = app($class);

            if ($probe->key() === $key) {
                return $probe;
            }
        }

        return null;
    }

    /**
     * Probes aplicáveis ao escopo (sem checar permissão).
     *
     * @return list<CapabilityProbe>
     */
    public function applicable(CapabilityScope $scope): array
    {
        if ($scope->isOverview()) {
            return array_map(fn (string $class) => app($class), self::OVERVIEW_PROBES);
        }

        return array_values(array_filter(
            array_map(fn (string $class) => app($class), self::PROBES),
            fn (CapabilityProbe $probe) => $probe->supports($scope),
        ));
    }

    /**
     * Roda os probes aplicáveis que o usuário pode ver. Resultado em cache curto por (tenant, usuário, escopo).
     *
     * @return array{checked: list<array<string, mixed>>, skipped_without_permission: list<string>, failed: list<string>}
     */
    public function run(User $user, CapabilityScope $scope): array
    {
        $ttl = (int) config('ai_capabilities.probe_cache_seconds', 60);
        $cacheKey = implode(':', [
            'copilot-probes',
            tenancy()->initialized ? (string) tenant('id') : 'central',
            $user->id,
            md5(json_encode([$scope->agentKey, $scope->documentType, $scope->titleDirection, $scope->record, $scope->selectedIds])),
        ]);

        $compute = fn () => $this->execute($user, $scope);

        return $ttl > 0 ? Cache::remember($cacheKey, $ttl, $compute) : $compute();
    }

    /**
     * @return array{checked: list<array<string, mixed>>, skipped_without_permission: list<string>, failed: list<string>}
     */
    private function execute(User $user, CapabilityScope $scope): array
    {
        $checked = [];
        $skipped = [];
        $failed = [];

        foreach ($this->applicable($scope) as $probe) {
            if (! $user->can($probe->permission())) {
                $skipped[] = $probe->label();

                continue;
            }

            try {
                $checked[] = $probe->run($scope)->toArray();
            } catch (Throwable $exception) {
                report($exception);
                $failed[] = $probe->label();
            }
        }

        return [
            'checked' => $checked,
            'skipped_without_permission' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * Valores monetários por probe_ref (usado para validar o painel de dinheiro).
     *
     * @param  array{checked: list<array<string, mixed>>}  $run
     * @return array<string, array{amount: float, amount_class: string}>
     */
    public static function amountsByRef(array $run): array
    {
        $amounts = [];

        foreach ($run['checked'] as $result) {
            if (isset($result['amount'], $result['amount_class'])) {
                $amounts[$result['probe_ref']] = ['amount' => (float) $result['amount'], 'amount_class' => $result['amount_class']];
            }
        }

        return $amounts;
    }
}
