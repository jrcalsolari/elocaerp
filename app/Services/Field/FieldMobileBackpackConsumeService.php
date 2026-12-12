<?php

namespace App\Services\Field;

use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Stock\StockLedger;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class FieldMobileBackpackConsumeService
{
    public function __construct(
        private readonly FieldBackpackService $backpacks,
        private readonly FieldModuleRegistry $modules,
        private readonly StockLedger $ledger,
    ) {}

    public function consume(
        FieldTechnician $technician,
        FieldVisit $visit,
        Product $product,
        float $quantity,
        ?string $userId = null,
    ): StockMovement {
        if (! $this->modules->isEnabled('stock')) {
            throw ValidationException::withMessages(['product_id' => ['Módulo de estoque desabilitado.']]);
        }

        if ($visit->responsible_technician_id !== $technician->id) {
            throw ValidationException::withMessages(['field_visit_id' => ['Visita não pertence ao técnico.']]);
        }

        $warehouse = $this->backpacks->ensureForTechnician($technician);
        if ($warehouse === null) {
            throw ValidationException::withMessages(['product_id' => ['Mochila não configurada.']]);
        }

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => ['Quantidade inválida.']]);
        }

        try {
            return $this->ledger->adjustSale(
                $product,
                $warehouse,
                -abs($quantity),
                'Consumo visita '.$visit->id,
                $userId,
                $visit,
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['quantity' => [$exception->getMessage()]]);
        }
    }
}
