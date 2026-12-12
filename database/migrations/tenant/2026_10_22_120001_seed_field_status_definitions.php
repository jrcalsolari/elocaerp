<?php

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $catalog = [
            EntityType::FieldVisit->value => [
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'gray', 'is_default' => true, 'sort_order' => 10],
                ['key' => 'scheduled', 'label' => 'Agendada', 'color' => 'blue', 'sort_order' => 11],
                ['key' => 'en_route', 'label' => 'Em deslocamento', 'color' => 'gray', 'sort_order' => 12],
                ['key' => 'in_progress', 'label' => 'Em andamento', 'color' => 'amber', 'sort_order' => 13],
                ['key' => 'paused', 'label' => 'Pausada', 'color' => 'amber', 'sort_order' => 14],
                ['key' => 'completed', 'label' => 'Concluída', 'color' => 'green', 'blocks_editing' => true, 'sort_order' => 15],
                ['key' => 'impeded', 'label' => 'Impedida', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 16],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'purple', 'blocks_editing' => true, 'sort_order' => 17],
            ],
            EntityType::FieldPending->value => [
                ['key' => 'open', 'label' => 'Aberta', 'color' => 'amber', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'in_progress', 'label' => 'Em tratativa', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'resolved', 'label' => 'Resolvida', 'color' => 'green', 'blocks_editing' => true, 'sort_order' => 3],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 4],
            ],
        ];

        foreach ($catalog as $entityType => $statuses) {
            foreach ($statuses as $status) {
                StatusDefinition::query()->updateOrCreate(
                    ['entity_type' => $entityType, 'key' => $status['key']],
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
    }

    public function down(): void
    {
        StatusDefinition::query()
            ->whereIn('entity_type', [EntityType::FieldVisit->value, EntityType::FieldPending->value])
            ->delete();
    }
};
