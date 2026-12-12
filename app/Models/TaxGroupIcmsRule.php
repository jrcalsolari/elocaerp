<?php

namespace App\Models;

use App\Models\Concerns\HasTaxGroupRuleScopes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxGroupIcmsRule extends Model
{
    use HasTaxGroupRuleScopes;

    protected $fillable = [
        'tax_group_id',
        'branch_id',
        'branch_scope',
        'state_code',
        'state_scope',
        'cst',
        'origin',
        'bc_modality',
        'bc_reduction_percent',
        'rate_percent',
        'fcp_rate',
        'deferral_percent',
        'st_bc_modality',
        'st_bc_reduction',
        'st_mva_percent',
        'st_rate',
        'fcp_st_rate',
        'interstate_rate_percent',
        'difal_bc_mode',
        'discount_exempt',
        'rule_scope',
    ];

    protected function naturePivotTable(): string
    {
        return 'tax_group_icms_rule_natures';
    }

    protected function naturePivotForeignKey(): string
    {
        return 'tax_group_icms_rule_id';
    }

    public function taxGroup(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class);
    }
}
