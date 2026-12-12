<?php

namespace App\Ai\Capabilities\Simulations;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\Definitions\CommercialDiscountSimulation;
use App\Ai\Capabilities\Simulations\Definitions\EquipmentPurchaseSimulation;
use App\Ai\Capabilities\Simulations\Definitions\PriceAdjustmentSimulation;
use App\Ai\Capabilities\Simulations\Definitions\ReceivableAnticipationSimulation;
use App\Ai\Capabilities\Simulations\Definitions\RentalCancellationSimulation;
use App\Ai\Capabilities\Simulations\Definitions\RentalExtensionSimulation;
use App\Ai\Capabilities\Simulations\Definitions\TitleRenegotiationSimulation;
use App\Models\User;
use App\Support\Expressions\SafeExpressionException;

class SimulationCatalog
{
    /** Situações em que o documento está encerrado e não aceita mais desconto ou prorrogação. */
    public const CLOSED_DOCUMENT_STATUSES = ['cancelled', 'completed'];

    /** @var list<class-string<DecisionSimulation>> */
    private const SIMULATIONS = [
        CommercialDiscountSimulation::class,
        RentalExtensionSimulation::class,
        ReceivableAnticipationSimulation::class,
        TitleRenegotiationSimulation::class,
        PriceAdjustmentSimulation::class,
        RentalCancellationSimulation::class,
        EquipmentPurchaseSimulation::class,
    ];

    /**
     * Simulações que fazem sentido aqui e que de fato montam com dados reais (ex.: documento cancelado não simula desconto).
     *
     * @return list<DecisionSimulation>
     */
    public function applicable(User $user, CapabilityScope $scope): array
    {
        return array_values(array_filter(
            array_map(fn (string $class) => app($class), self::SIMULATIONS),
            fn (DecisionSimulation $simulation) => $simulation->isApplicable($scope)
                && $user->can($simulation->permission())
                && $this->buildable($simulation, $scope),
        ));
    }

    private function buildable(DecisionSimulation $simulation, CapabilityScope $scope): bool
    {
        try {
            return $simulation->build($scope) !== null;
        } catch (SafeExpressionException $exception) {
            report($exception);

            return false;
        }
    }

    public function find(User $user, CapabilityScope $scope, string $key): ?DecisionSimulation
    {
        foreach ($this->applicable($user, $scope) as $simulation) {
            if ($simulation->key() === $key) {
                return $simulation;
            }
        }

        return null;
    }

    public static function labelFor(string $key): ?string
    {
        foreach (self::SIMULATIONS as $class) {
            $simulation = app($class);

            if ($simulation->key() === $key) {
                return $simulation->label();
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_map(fn (string $class) => app($class)->key(), self::SIMULATIONS);
    }
}
