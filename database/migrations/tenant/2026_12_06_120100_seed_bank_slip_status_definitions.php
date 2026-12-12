<?php

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Database\Migrations\Migration;

/**
 * Situações dos boletos passam a ter o nome editável em Status; as chaves seguem o ciclo bancário (CNAB).
 */
return new class extends Migration
{
    public function up(): void
    {
        $statuses = [
            ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
            ['key' => 'remitted', 'label' => 'Remessado', 'color' => 'blue', 'sort_order' => 2],
            ['key' => 'registered', 'label' => 'Registrado', 'color' => 'blue', 'sort_order' => 3],
            ['key' => 'write_off_pending', 'label' => 'Pendente baixa no banco', 'color' => 'amber', 'sort_order' => 4],
            ['key' => 'rejected', 'label' => 'Rejeitado', 'color' => 'red', 'sort_order' => 5],
            ['key' => 'paid', 'label' => 'Pago', 'color' => 'green', 'sort_order' => 6],
            ['key' => 'written_off', 'label' => 'Baixado no banco', 'color' => 'gray', 'sort_order' => 7],
            ['key' => 'protested', 'label' => 'Protestado', 'color' => 'amber', 'sort_order' => 8],
            ['key' => 'negativated', 'label' => 'Negativado', 'color' => 'red', 'sort_order' => 9],
            ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'gray', 'sort_order' => 10],
        ];

        foreach ($statuses as $status) {
            StatusDefinition::query()->firstOrCreate(
                ['entity_type' => EntityType::BankSlip->value, 'key' => $status['key']],
                array_merge([
                    'is_active' => true,
                    'is_default' => false,
                    'affects_stock' => false,
                    'affects_financial' => false,
                    'blocks_editing' => false,
                    'show_in_listing' => true,
                ], $status),
            );
        }
    }

    public function down(): void
    {
        StatusDefinition::query()->where('entity_type', EntityType::BankSlip->value)->delete();
    }
};
