<?php

namespace App\Models;

use App\Enums\FiscalDocumentType;
use App\Enums\RecordOrigin;
use App\Models\Concerns\HasStatusDefinition;
use App\Models\Concerns\ScopesByBranchAccess;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class FiscalDocument extends Model
{
    use HasStatusDefinition;
    use ScopesByBranchAccess;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'type',
        'status',
        'record_origin',
        'number',
        'access_key',
        'parent_id',
        'commercial_document_id',
        'billing_cycle_id',
        'partner_id',
        'branch_id',
        'issue_date',
        'competence_date',
        'due_date',
        'subtotal',
        'tax_total',
        'total',
        'gross_amount',
        'withholding_amount',
        'net_amount',
        'metadata',
        'model',
        'series',
        'fin_nfe',
        'tp_ente_gov',
        'tp_oper_gov',
        'g_compra_gov',
        'tax_snapshot',
        'withholdings',
        'dps_payload',
        'xml_content',
        'protocol',
        'receipt',
        'status_code',
        'status_message',
        'environment',
        'authorized_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => FiscalDocumentType::class,
            'record_origin' => RecordOrigin::class,
            'issue_date' => 'date',
            'competence_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'metadata' => 'array',
            'g_compra_gov' => 'array',
            'tax_snapshot' => 'array',
            'withholdings' => 'array',
            'dps_payload' => 'array',
            'authorized_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(FiscalDocumentItem::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function billingCycle(): BelongsTo
    {
        return $this->belongsTo(BillingCycle::class);
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(FiscalDocumentEvent::class);
    }

    public function financialTitles(): HasMany
    {
        return $this->hasMany(FinancialTitle::class);
    }

    public function isRentalInvoice(): bool
    {
        return $this->type === FiscalDocumentType::RentalInvoice;
    }
}
