<?php

namespace App\Models;

use App\Models\Concerns\HasTaxGroupRuleScopes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxGroupIpiRule extends Model
{
    use HasTaxGroupRuleScopes;

    protected $fillable = [
        'tax_group_id',
        'branch_id',
        'branch_scope',
        'cst',
        'classification_code',
        'calculation_type',
        'rate_percent',
        'rate_amount',
    ];

    protected function naturePivotTable(): string
    {
        return 'tax_group_ipi_rule_natures';
    }

    protected function naturePivotForeignKey(): string
    {
        return 'tax_group_ipi_rule_id';
    }

    public function taxGroup(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class);
    }
}
