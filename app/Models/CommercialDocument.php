<?php

namespace App\Models;

use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasStatusDefinition;
use App\Models\Concerns\ScopesByBranchAccess;
use App\Models\Concerns\ScopesByWarehouseAccess;
use App\Services\Commercial\RentalStateMachine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class CommercialDocument extends Model
{
    use HasAttachments;
    use HasStatusDefinition;
    use LogsActivity;
    use ScopesByBranchAccess;
    use ScopesByWarehouseAccess;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'type',
        'status',
        'number',
        'branch_id',
        'warehouse_id',
        'field_activity_type_id',
        'partner_address_id',
        'sla_policy_id',
        'cost_center_id',
        'price_table_id',
        'sales_channel_id',
        'priority',
        'entry_at',
        'due_at',
        'other_amount',
        'show_total_on_print',
        'pdv_session_id',
        'parent_id',
        'origin_document_id',
        'predecessor_id',
        'scheduled_date',
        'occurred_at',
        'commitment_type',
        'availability_type',
        'operational_quantity',
        'inspector_id',
        'reservation_product_id',
        'asset_id',
        'issue_date',
        'valid_until',
        'start_date',
        'end_date',
        'adjustment_index',
        'adjustment_percent',
        'adjustment_frequency_months',
        'adjustment_base_date',
        'last_adjusted_at',
        'early_termination_penalty_percent',
        'late_return_daily_fee',
        'subtotal',
        'discount',
        'freight_amount',
        'mod_frete',
        'total',
        'notes',
        'metadata',
        'public_process_number',
        'public_contract_number',
        'commitment_number',
        'purchase_order_number',
        'coproperty_cib',
        'labor_assignment',
        'presencial_dispensa_licitacao',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => CommercialDocumentType::class,
            'commitment_type' => CommitmentType::class,
            'availability_type' => AvailabilityType::class,
            'operational_quantity' => 'decimal:4',
            'scheduled_date' => 'date:Y-m-d',
            'occurred_at' => 'datetime',
            'issue_date' => 'date:Y-m-d',
            'adjustment_percent' => 'decimal:4',
            'adjustment_frequency_months' => 'integer',
            'adjustment_base_date' => 'date:Y-m-d',
            'last_adjusted_at' => 'date:Y-m-d',
            'early_termination_penalty_percent' => 'decimal:4',
            'late_return_daily_fee' => 'decimal:2',
            'entry_at' => 'datetime',
            'due_at' => 'datetime',
            'valid_until' => 'date:Y-m-d',
            'other_amount' => 'decimal:2',
            'show_total_on_print' => 'boolean',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'freight_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'labor_assignment' => 'boolean',
            'presencial_dispensa_licitacao' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /**
     * Filial de quem não informou uma (copiloto, API, integrações): a do depósito do documento, senão a principal,
     * a mesma que o formulário da tela já traz preenchida. Sem filial o documento não fatura (parametrização fiscal).
     */
    private function defaultBranchId(): ?string
    {
        $fromWarehouse = $this->warehouse_id !== null
            ? Warehouse::query()->whereKey($this->warehouse_id)->value('branch_id')
            : null;

        return $fromWarehouse ?? Branch::query()->where('is_main', true)->where('active', true)->value('id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }

            $model->branch_id ??= $model->defaultBranchId();
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(Maintenance::class, 'commercial_document_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function priceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class);
    }

    public function salesChannel(): BelongsTo
    {
        return $this->belongsTo(SalesChannel::class);
    }

    public function pdvSession(): BelongsTo
    {
        return $this->belongsTo(PdvCashSession::class, 'pdv_session_id');
    }

    /**
     * Locações em situação que ainda admite envio físico.
     */
    public function scopeShippableForShipment(Builder $query): Builder
    {
        return $query
            ->where('type', CommercialDocumentType::Rental)
            ->whereIn('status', RentalStateMachine::shippableStatuses());
    }

    /**
     * Exclui reservas, envios, retornos e vistorias de listagens comerciais.
     */
    public function scopeCommercialOnly(Builder $query): Builder
    {
        return $query->whereNotIn('type', [
            CommercialDocumentType::Reservation->value,
            CommercialDocumentType::Shipment->value,
            CommercialDocumentType::RentalReturn->value,
            CommercialDocumentType::Inspection->value,
        ]);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CommercialDocumentItem::class, 'commercial_document_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(CommercialDocumentParty::class, 'commercial_document_id');
    }

    /**
     * Parte cliente do documento (papel customer ou client).
     */
    public function customer(): HasOne
    {
        return $this->hasOne(CommercialDocumentParty::class, 'commercial_document_id')
            ->whereIn('role', ['customer', 'client']);
    }

    public function attachParty(?string $partnerId, string $role): void
    {
        if (! filled($partnerId)) {
            return;
        }

        $this->parties()->create([
            'partner_id' => $partnerId,
            'role' => $role,
        ]);
    }

    public function billingCycles(): HasMany
    {
        return $this->hasMany(BillingCycle::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(OperationalCommitment::class, 'origin_document_id');
    }

    /** @deprecated Use reservations() */
    public function commitments(): HasMany
    {
        return $this->reservations();
    }

    public function originDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origin_document_id');
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'predecessor_id');
    }

    public function operationalShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'origin_document_id');
    }

    public function operationalReturns(): HasMany
    {
        return $this->hasMany(ReturnEntry::class, 'origin_document_id');
    }

    /** @deprecated Use operationalShipments() / operationalReturns() */
    public function movements(): HasMany
    {
        return $this->operationalShipments();
    }

    public function slaPolicy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class);
    }

    public function fieldVisits(): HasMany
    {
        return $this->hasMany(FieldVisit::class);
    }

    public function fieldActivityType(): BelongsTo
    {
        return $this->belongsTo(FieldActivityType::class);
    }

    public function serviceAddress(): BelongsTo
    {
        return $this->belongsTo(PartnerAddress::class, 'partner_address_id');
    }

    public function fiscalDocuments(): HasMany
    {
        return $this->hasMany(FiscalDocument::class);
    }

    public function financialTitles(): HasMany
    {
        return $this->hasMany(FinancialTitle::class);
    }

    public function ticketDetails(): HasOne
    {
        return $this->hasOne(TicketDetail::class, 'commercial_document_id');
    }

    public function ticketOccurrences(): HasMany
    {
        return $this->hasMany(TicketOccurrence::class)->orderByDesc('occurred_at');
    }

    public function stageIntervals(): HasMany
    {
        return $this->hasMany(TicketStageInterval::class)->orderBy('entered_at');
    }

    public function documentStatusIntervals(): HasMany
    {
        return $this->hasMany(DocumentStatusInterval::class)->orderBy('entered_at');
    }

    public function serviceOrderChild(): HasOne
    {
        return $this->hasOne(self::class, 'parent_id')
            ->where('type', CommercialDocumentType::ServiceOrder);
    }

    /**
     * Histórico de alterações dos campos de negócio (usado pelo "Explicar histórico" do copiloto).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'number', 'issue_date', 'start_date', 'end_date', 'due_at', 'valid_until', 'subtotal', 'discount', 'freight_amount', 'other_amount', 'total', 'price_table_id', 'cost_center_id', 'branch_id', 'notes', 'adjustment_index', 'adjustment_percent', 'last_adjusted_at', 'early_termination_penalty_percent', 'late_return_daily_fee'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
