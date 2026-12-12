<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Vínculo ID externo × ID interno: indica que um evento posterior com o mesmo ID externo é atualização.
 *
 * @property string $id
 * @property string $source_system
 * @property string $entity_key
 * @property string $external_id
 * @property string $internal_type
 * @property string $internal_id
 */
class InboundWebhookRecordLink extends Model
{
    protected $fillable = [
        'source_system',
        'entity_key',
        'external_id',
        'internal_type',
        'internal_id',
        'parent_link_id',
        'inbound_webhook_id',
        'last_delivery_id',
    ];

    public function internal(): MorphTo
    {
        return $this->morphTo('internal', 'internal_type', 'internal_id');
    }

    public function parentLink(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_link_id');
    }
}
