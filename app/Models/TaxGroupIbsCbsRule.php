<?php

namespace App\Models;

use App\Models\Concerns\HasTaxGroupRuleScopes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxGroupIbsCbsRule extends Model
{
    use HasTaxGroupRuleScopes;

    protected $fillable = [
        'tax_group_id',
        'branch_id',
        'branch_scope',
        'tax_classification',
        'cst_code',
        'class_trib_code',
        'cst_reg',
        'class_trib_reg',
        'c_cred_pres',
        'cbs_rate',
        'cbs_deferral_rate',
        'cbs_reduction_rate',
        'ibs_state_rate',
        'ibs_state_deferral',
        'ibs_state_reduction',
        'ibs_municipal_rate',
        'ibs_municipal_deferral',
        'ibs_municipal_reduction',
        'is_rate',
    ];

    protected function naturePivotTable(): string
    {
        return 'tax_group_ibs_cbs_rule_natures';
    }

    protected function naturePivotForeignKey(): string
    {
        return 'tax_group_ibs_cbs_rule_id';
    }

    public function taxGroup(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class);
    }
}
