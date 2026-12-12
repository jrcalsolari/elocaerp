<?php

namespace App\Support\Realtime;

use App\Enums\CommercialDocumentType;
use App\Events\Realtime\ListRecordUpdated;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\TicketDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

final class ListRecordBroadcaster
{
    /** @var list<string> */
    private const WATCHED_ATTRIBUTES = [
        'status',
        'number',
        'total',
        'amount',
        'paid_amount',
        'due_date',
        'due_at',
        'issue_date',
        'notes',
        'description',
        'priority',
        'entry_at',
        'created_at',
    ];

    public static function broadcastCreated(Model $model): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $payload = self::buildPayload($model, created: true);

        if ($payload === null) {
            return;
        }

        ListRecordUpdated::dispatch((string) tenant('id'), $payload);
    }

    public static function broadcastUpdated(Model $model): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (! self::hasUsefulChanges($model)) {
            return;
        }

        $payload = self::buildPayload($model, created: false);

        if ($payload === null) {
            return;
        }

        ListRecordUpdated::dispatch((string) tenant('id'), $payload);
    }

    public static function broadcastRemoved(Model $model): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $entities = self::entitiesFor($model);

        if ($entities === []) {
            return;
        }

        ListRecordUpdated::dispatch((string) tenant('id'), [
            'entities' => $entities,
            'id' => (string) $model->getKey(),
            'status' => self::statusValue($model),
            'previous_status' => null,
            'created' => false,
            'removed' => true,
            'patch' => [],
            'card' => null,
        ]);
    }

    public static function broadcastTicketDetail(TicketDetail $detail): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $ticket = $detail->commercialDocument;

        if (! $ticket instanceof CommercialDocument) {
            $ticket = CommercialDocument::query()->find($detail->commercial_document_id);
        }

        if (! $ticket instanceof CommercialDocument) {
            return;
        }

        self::broadcastUpdated($ticket);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function buildPayload(Model $model, bool $created): ?array
    {
        $entities = self::entitiesFor($model);

        if ($entities === []) {
            return null;
        }

        $status = self::statusValue($model);
        $previousStatus = $created
            ? null
            : self::originalStatusValue($model);

        return [
            'entities' => $entities,
            'id' => (string) $model->getKey(),
            'status' => $status,
            'previous_status' => $previousStatus,
            'created' => $created,
            'removed' => false,
            'patch' => $created ? [] : self::buildPatch($model),
            'card' => $created ? self::buildCardSnapshot($model) : null,
        ];
    }

    /**
     * @return list<string>
     */
    public static function entitiesFor(Model $model): array
    {
        if ($model instanceof Shipment) {
            return ['shipment'];
        }

        if ($model instanceof ReturnEntry) {
            return ['stock_return'];
        }

        if ($model instanceof Inspection) {
            return ['inspection'];
        }

        if ($model instanceof OperationalCommitment) {
            return [];
        }

        return match ($model::class) {
            CommercialDocument::class => self::entitiesForCommercialDocument($model),
            FinancialTitle::class => ['financial_title'],
            FiscalDocument::class => ['fiscal_document'],
            BillingCycle::class => ['billing_cycle'],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private static function entitiesForCommercialDocument(CommercialDocument $document): array
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        if ($type === null) {
            return [];
        }

        return match ($type) {
            CommercialDocumentType::Quotation => ['quotation'],
            CommercialDocumentType::Rental => ['rental', 'contract'],
            CommercialDocumentType::Sale => ['sale'],
            CommercialDocumentType::PurchaseOrder => ['purchase'],
            CommercialDocumentType::PurchaseQuote => ['purchase_quote'],
            CommercialDocumentType::ServiceOrder => ['service_order'],
            CommercialDocumentType::Ticket => ['ticket'],
            CommercialDocumentType::SaleReturn => ['sale'],
            CommercialDocumentType::Shipment => ['shipment'],
            CommercialDocumentType::RentalReturn => ['stock_return'],
            CommercialDocumentType::Inspection => ['inspection'],
            CommercialDocumentType::Reservation => [],
            default => [],
        };
    }

    private static function hasUsefulChanges(Model $model): bool
    {
        if ($model->wasRecentlyCreated) {
            return true;
        }

        foreach (self::WATCHED_ATTRIBUTES as $attribute) {
            if ($model->wasChanged($attribute)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildPatch(Model $model): array
    {
        $patch = [
            'id' => $model->getKey(),
            'status' => self::statusValue($model),
        ];

        foreach (self::WATCHED_ATTRIBUTES as $attribute) {
            if (! $model->wasChanged($attribute)) {
                continue;
            }

            $patch[$attribute] = $model->getAttribute($attribute);
        }

        if ($model instanceof CommercialDocument
            && ! $model instanceof Shipment
            && ! $model instanceof ReturnEntry
            && ! $model instanceof Inspection
            && ! $model instanceof OperationalCommitment) {
            $patch = array_merge($patch, self::commercialDocumentRelations($model));
        }

        if ($model instanceof FinancialTitle) {
            $patch = array_merge($patch, self::financialTitleRelations($model));
        }

        if ($model instanceof FiscalDocument) {
            $patch = array_merge($patch, self::fiscalDocumentRelations($model));
        }

        if ($model instanceof Inspection) {
            $patch = array_merge($patch, self::inspectionRelations($model));
        }

        if ($model instanceof Shipment || $model instanceof ReturnEntry) {
            $patch = array_merge($patch, self::operationalMovementRelations($model));
        }

        if ($model instanceof BillingCycle) {
            $patch = array_merge($patch, self::billingCycleRelations($model));
        }

        return $patch;
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildCardSnapshot(Model $model): array
    {
        if ($model instanceof Shipment || $model instanceof ReturnEntry) {
            $model->loadMissing([
                'originDocument:id,number',
                'originDocument.customer.partner:id,name',
                'branch:id,name',
                'warehouse:id,name',
            ]);

            return self::serializeOperationalMovement($model);
        }

        if ($model instanceof Inspection) {
            $model->loadMissing(['asset:id,asset_tag,serial_number']);

            return self::serializeInspection($model);
        }

        if ($model instanceof CommercialDocument) {
            $model->loadMissing([
                'parties.partner:id,name',
                'branch:id,name',
                'parent:id,number',
                'asset:id,asset_tag,serial_number',
                'ticketDetails',
            ]);

            return self::serializeCommercialDocument($model);
        }

        if ($model instanceof FinancialTitle) {
            $model->loadMissing(['partner:id,name']);

            return self::serializeFinancialTitle($model);
        }

        if ($model instanceof FiscalDocument) {
            $model->loadMissing(['partner:id,name', 'branch:id,name']);

            return self::serializeFiscalDocument($model);
        }

        if ($model instanceof Inspection) {
            $model->loadMissing(['asset:id,asset_tag,serial_number']);

            return self::serializeInspection($model);
        }

        if ($model instanceof Shipment || $model instanceof ReturnEntry) {
            $model->loadMissing([
                'originDocument:id,number',
                'originDocument.customer.partner:id,name',
                'branch:id,name',
                'warehouse:id,name',
            ]);

            return self::serializeOperationalMovement($model);
        }

        if ($model instanceof BillingCycle) {
            $model->loadMissing(['document:id,number']);

            return self::serializeBillingCycle($model);
        }

        return $model->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeCommercialDocument(CommercialDocument $document): array
    {
        $data = Arr::only($document->toArray(), [
            'id',
            'number',
            'status',
            'type',
            'total',
            'due_at',
            'issue_date',
            'created_at',
            'priority',
            'notes',
        ]);

        if ($document->relationLoaded('parties')) {
            $data['parties'] = $document->parties->map(fn ($party) => [
                'role' => $party->role,
                'partner' => $party->relationLoaded('partner') && $party->partner
                    ? ['id' => $party->partner->id, 'name' => $party->partner->name]
                    : null,
            ])->values()->all();
        }

        if ($document->relationLoaded('branch') && $document->branch) {
            $data['branch'] = ['id' => $document->branch->id, 'name' => $document->branch->name];
        }

        if ($document->relationLoaded('parent') && $document->parent) {
            $data['parent'] = ['id' => $document->parent->id, 'number' => $document->parent->number];
        }

        if ($document->relationLoaded('asset') && $document->asset) {
            $data['asset'] = [
                'id' => $document->asset->id,
                'asset_tag' => $document->asset->asset_tag,
                'serial_number' => $document->asset->serial_number,
            ];
        }

        if ($document->relationLoaded('ticketDetails') && $document->ticketDetails) {
            $data['ticket_details'] = $document->ticketDetails->toArray();
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeFinancialTitle(FinancialTitle $title): array
    {
        $data = Arr::only($title->toArray(), [
            'id',
            'status',
            'description',
            'amount',
            'paid_amount',
            'due_date',
            'issue_date',
            'created_at',
        ]);

        if ($title->relationLoaded('partner') && $title->partner) {
            $data['partner'] = ['id' => $title->partner->id, 'name' => $title->partner->name];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeFiscalDocument(FiscalDocument $document): array
    {
        $data = Arr::only($document->toArray(), [
            'id',
            'status',
            'number',
            'total',
            'due_date',
            'issue_date',
            'created_at',
            'type',
        ]);

        if ($document->relationLoaded('partner') && $document->partner) {
            $data['partner'] = ['id' => $document->partner->id, 'name' => $document->partner->name];
        }

        if ($document->relationLoaded('branch') && $document->branch) {
            $data['branch'] = ['id' => $document->branch->id, 'name' => $document->branch->name];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeInspection(Inspection $inspection): array
    {
        $data = Arr::only($inspection->toArray(), [
            'id',
            'status',
            'notes',
            'created_at',
            'inspected_at',
        ]);

        if ($inspection->relationLoaded('asset') && $inspection->asset) {
            $data['asset'] = [
                'id' => $inspection->asset->id,
                'asset_tag' => $inspection->asset->asset_tag,
                'serial_number' => $inspection->asset->serial_number,
            ];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeOperationalMovement(Shipment|ReturnEntry $movement): array
    {
        $data = Arr::only($movement->toArray(), [
            'id',
            'status',
            'type',
            'scheduled_date',
            'occurred_at',
            'created_at',
            'notes',
        ]);

        if ($movement->relationLoaded('originDocument') && $movement->originDocument) {
            $data['document'] = ['id' => $movement->originDocument->id, 'number' => $movement->originDocument->number];

            if ($movement->originDocument->relationLoaded('customer') && $movement->originDocument->customer) {
                $party = $movement->originDocument->customer;
                $data['document']['customer'] = [
                    'id' => $party->id,
                    'role' => $party->role,
                    'partner' => $party->relationLoaded('partner') && $party->partner
                        ? ['id' => $party->partner->id, 'name' => $party->partner->name]
                        : null,
                ];
            }
        }

        if ($movement->relationLoaded('branch') && $movement->branch) {
            $data['branch'] = ['id' => $movement->branch->id, 'name' => $movement->branch->name];
        }

        if ($movement->relationLoaded('warehouse') && $movement->warehouse) {
            $data['warehouse'] = ['id' => $movement->warehouse->id, 'name' => $movement->warehouse->name];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeBillingCycle(BillingCycle $cycle): array
    {
        $data = Arr::only($cycle->toArray(), [
            'id',
            'status',
            'amount',
            'due_date',
            'period_start',
            'period_end',
            'cycle_number',
            'created_at',
        ]);

        if ($cycle->relationLoaded('document') && $cycle->document) {
            $data['document'] = ['id' => $cycle->document->id, 'number' => $cycle->document->number];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function commercialDocumentRelations(CommercialDocument $document): array
    {
        if (! $document->wasChanged('status') && ! $document->wasChanged('priority')) {
            return [];
        }

        $document->loadMissing(['ticketDetails']);

        $extra = [];

        if ($document->relationLoaded('ticketDetails') && $document->ticketDetails) {
            $extra['ticket_details'] = $document->ticketDetails->toArray();
        }

        return $extra;
    }

    /**
     * @return array<string, mixed>
     */
    private static function financialTitleRelations(FinancialTitle $title): array
    {
        if (! $title->wasChanged(['amount', 'paid_amount', 'description', 'due_date'])) {
            return [];
        }

        $title->loadMissing(['partner:id,name']);

        if ($title->relationLoaded('partner') && $title->partner) {
            return ['partner' => ['id' => $title->partner->id, 'name' => $title->partner->name]];
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fiscalDocumentRelations(FiscalDocument $document): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function inspectionRelations(Inspection $inspection): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function operationalMovementRelations(Shipment|ReturnEntry $movement): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function billingCycleRelations(BillingCycle $cycle): array
    {
        return [];
    }

    private static function statusValue(Model $model): string
    {
        $status = $model->getAttribute('status');

        if ($status instanceof \BackedEnum) {
            return $status->value;
        }

        return (string) $status;
    }

    private static function originalStatusValue(Model $model): ?string
    {
        if (! $model->wasChanged('status')) {
            return self::statusValue($model);
        }

        $original = $model->getOriginal('status');

        if ($original instanceof \BackedEnum) {
            return $original->value;
        }

        return $original !== null ? (string) $original : null;
    }
}
