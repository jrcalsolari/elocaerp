<?php

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Database\Migrations\Migration;

/**
 * Situações dos webhooks de entrada e dos eventos recebidos, com rótulos editáveis em Status.
 */
return new class extends Migration
{
    public function up(): void
    {
        $catalogs = [
            EntityType::InboundWebhook->value => [
                ['key' => 'active', 'label' => 'Ativo', 'color' => 'green', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'paused', 'label' => 'Pausado', 'color' => 'gray', 'sort_order' => 2],
            ],
            EntityType::InboundWebhookDelivery->value => [
                ['key' => 'received', 'label' => 'Recebido', 'color' => 'blue', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'processing', 'label' => 'Processando', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'succeeded', 'label' => 'Concluído', 'color' => 'green', 'sort_order' => 3],
                ['key' => 'filtered', 'label' => 'Ignorado pelo filtro', 'color' => 'gray', 'sort_order' => 4],
                ['key' => 'locked', 'label' => 'Bloqueado pela situação', 'color' => 'amber', 'sort_order' => 5],
                ['key' => 'failed', 'label' => 'Falhou', 'color' => 'red', 'sort_order' => 6],
                ['key' => 'rejected', 'label' => 'Rejeitado', 'color' => 'red', 'sort_order' => 7],
                ['key' => 'captured', 'label' => 'Amostra capturada', 'color' => 'purple', 'sort_order' => 8],
            ],
        ];

        foreach ($catalogs as $entityType => $statuses) {
            foreach ($statuses as $status) {
                StatusDefinition::query()->firstOrCreate(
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
            ->whereIn('entity_type', [EntityType::InboundWebhook->value, EntityType::InboundWebhookDelivery->value])
            ->delete();
    }
};
