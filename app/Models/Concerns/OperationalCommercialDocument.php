<?php

namespace App\Models\Concerns;

use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * Atributos e relações compartilhados por documentos operacionais (reserva, envio, retorno, vistoria).
 *
 * @mixin CommercialDocument
 */
trait OperationalCommercialDocument
{
    /**
     * Aceita o nome legado `commercial_document_id` em create/fill; o mutator abaixo grava em origin_document_id.
     */
    public function initializeOperationalCommercialDocument(): void
    {
        $this->mergeFillable(['commercial_document_id']);
    }

    /** @deprecated Use origin_document_id */
    protected function commercialDocumentId(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => $attributes['origin_document_id'] ?? null,
            set: fn (?string $value) => ['origin_document_id' => $value],
        );
    }

    public function originDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'origin_document_id');
    }

    /** @deprecated Use originDocument() */
    public function document(): BelongsTo
    {
        return $this->originDocument();
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'predecessor_id');
    }

    public function successors(): HasMany
    {
        return $this->hasMany(CommercialDocument::class, 'predecessor_id');
    }

    public function carrierParty(): HasOne
    {
        return $this->hasOne(CommercialDocumentParty::class, 'commercial_document_id')
            ->where('role', 'carrier');
    }

    public function carrier(): HasOneThrough
    {
        return $this->hasOneThrough(
            Partner::class,
            CommercialDocumentParty::class,
            'commercial_document_id',
            'id',
            'id',
            'partner_id',
        )->where('commercial_document_parties.role', 'carrier');
    }

    /**
     * Transportadora via parties (persistência unificada).
     */
    public function syncCarrier(?string $partnerId): void
    {
        $this->parties()->where('role', 'carrier')->delete();

        if (filled($partnerId)) {
            $this->parties()->create([
                'partner_id' => $partnerId,
                'role' => 'carrier',
            ]);
        }
    }

    public function resolveCarrierId(): ?string
    {
        $this->loadMissing('carrierParty');

        return $this->carrierParty?->partner_id;
    }
}
