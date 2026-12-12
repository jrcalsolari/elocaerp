<?php

namespace App\Services\Integrations\Inbound;

use App\Models\InboundWebhook;
use App\Models\InboundWebhookRecordLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * De/para de IDs: o mesmo ID externo do mesmo sistema de origem sempre aponta para o mesmo registro interno.
 */
class InboundRecordLinkService
{
    public function find(string $sourceSystem, string $entityKey, ?string $externalId): ?InboundWebhookRecordLink
    {
        if ($externalId === null || $externalId === '') {
            return null;
        }

        return InboundWebhookRecordLink::query()
            ->where('source_system', $sourceSystem)
            ->where('entity_key', $entityKey)
            ->where('external_id', $externalId)
            ->first();
    }

    /**
     * Registro interno ainda existente (registros excluídos contam como sem vínculo: o evento cria de novo).
     *
     * @param  class-string<Model>  $modelClass
     */
    public function resolveRecord(?InboundWebhookRecordLink $link, string $modelClass): ?Model
    {
        if ($link === null) {
            return null;
        }

        return $modelClass::query()->find($link->internal_id);
    }

    public function remember(
        InboundWebhook $webhook,
        string $entityKey,
        string $externalId,
        Model $record,
        ?string $deliveryId,
    ): InboundWebhookRecordLink {
        return InboundWebhookRecordLink::query()->updateOrCreate(
            [
                'source_system' => $webhook->source_system,
                'entity_key' => $entityKey,
                'external_id' => $externalId,
            ],
            [
                'internal_type' => $record->getMorphClass(),
                'internal_id' => (string) $record->getKey(),
                'inbound_webhook_id' => $webhook->id,
                'last_delivery_id' => $deliveryId,
            ],
        );
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function usesSoftDeletes(string $modelClass): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);
    }
}
