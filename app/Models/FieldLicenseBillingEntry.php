<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldLicenseBillingEntry extends Model
{
    use HasUuids;

    protected $connection = 'central';

    protected $fillable = [
        'tenant_id',
        'billing_month',
        'active_licenses',
        'license_cap',
        'unit_price',
        'total_amount',
        'status',
        'tenant_financial_title_uuid',
        'tenant_fiscal_document_uuid',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'billing_month' => 'date',
            'active_licenses' => 'integer',
            'license_cap' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'issued_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
