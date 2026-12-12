<?php

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Database\Migrations\Migration;

/**
 * Situações das despesas de campo passam a ser um catálogo editável em Status, como as visitas e pendências.
 */
return new class extends Migration
{
    public function up(): void
    {
        $statuses = [
            ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
            ['key' => 'submitted', 'label' => 'Enviada', 'color' => 'blue', 'sort_order' => 2],
            ['key' => 'approved', 'label' => 'Aprovada', 'color' => 'green', 'sort_order' => 3],
            ['key' => 'rejected', 'label' => 'Rejeitada', 'color' => 'red', 'sort_order' => 4],
        ];

        foreach ($statuses as $status) {
            StatusDefinition::query()->firstOrCreate(
                ['entity_type' => EntityType::FieldExpense->value, 'key' => $status['key']],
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
        StatusDefinition::query()->where('entity_type', EntityType::FieldExpense->value)->delete();
    }
};
