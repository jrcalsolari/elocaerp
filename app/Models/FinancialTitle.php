<?php

namespace App\Models;

use App\Enums\FinancialTitleType;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class FinancialTitle extends Model
{
    use HasAttachments;
    use HasStatusDefinition;
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'type',
        'charge_kind',
        'status',
        'partner_id',
        'commercial_document_id',
        'billing_cycle_id',
        'fiscal_document_id',
        'cost_center_id',
        'chart_of_account_id',
        'payment_method_id',
        'description',
        'notes',
        'custom_fields',
        'amount',
        'gross_amount',
        'withholding_amount',
        'interest_amount',
        'discount_amount',
        'paid_amount',
        'due_date',
        'issue_date',
        'competence_date',
        'installment',
        'installments_total',
    ];

    protected function casts(): array
    {
        return [
            'type' => FinancialTitleType::class,
            'custom_fields' => 'array',
            'amount' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'interest_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_date' => 'date:Y-m-d',
            'issue_date' => 'date:Y-m-d',
            'competence_date' => 'date:Y-m-d',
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

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function fiscalDocument(): BelongsTo
    {
        return $this->belongsTo(FiscalDocument::class);
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }

    public function billingCycle(): BelongsTo
    {
        return $this->belongsTo(BillingCycle::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function hasDocumentOrigin(): bool
    {
        return filled($this->commercial_document_id) || filled($this->billing_cycle_id);
    }

    public function isManual(): bool
    {
        return ! $this->hasDocumentOrigin();
    }

    public function remainingAmount(): float
    {
        return max(0, (float) $this->amount - (float) $this->paid_amount);
    }

    public static function outstandingBalanceSql(): string
    {
        return 'CASE WHEN amount - COALESCE(paid_amount, 0) > 0 THEN amount - COALESCE(paid_amount, 0) ELSE 0 END';
    }

    public function isOverdue(): bool
    {
        if (! in_array($this->status, ['open', 'partial'], true) || ! $this->due_date) {
            return false;
        }

        return $this->due_date->isPast() && ! $this->due_date->isToday();
    }

    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'overdue' : (string) $this->status;
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(FinancialSettlement::class);
    }

    public function bankSlips(): HasMany
    {
        return $this->hasMany(BankSlip::class);
    }

    public function currentSlip(): HasOne
    {
        return $this->hasOne(BankSlip::class)
            ->where('is_current', true)
            ->latestOfMany();
    }

    public function currentBankSlip(): ?BankSlip
    {
        if ($this->relationLoaded('currentSlip')) {
            return $this->currentSlip;
        }

        return $this->bankSlips()->where('is_current', true)->latest()->first();
    }

    public function cnabOccurrences(): HasMany
    {
        return $this->hasMany(CnabOccurrence::class);
    }

    /**
     * Histórico de alterações dos campos de negócio (usado pelo "Explicar histórico" do copiloto).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'description', 'amount', 'due_date', 'partner_id', 'chart_of_account_id', 'cost_center_id', 'payment_method_id', 'interest_amount', 'discount_amount', 'paid_amount'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
