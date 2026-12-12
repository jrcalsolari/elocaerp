<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\TaxGroupIcmsRule;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

trait HasTaxGroupRuleScopes
{
    public static function bootHasTaxGroupRuleScopes(): void
    {
        static::saving(function (self $rule): void {
            $rule->branch_scope = filled($rule->branch_id) ? (string) $rule->branch_id : 'all';

            if ($rule instanceof TaxGroupIcmsRule) {
                $stateCode = strtoupper(trim((string) ($rule->state_code ?? '')));
                $rule->state_scope = $stateCode !== '' ? $stateCode : '';
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return class-string<OperationNature>
     */
    abstract protected function naturePivotTable(): string;

    abstract protected function naturePivotForeignKey(): string;

    public function operationNatures(): BelongsToMany
    {
        return $this->belongsToMany(
            OperationNature::class,
            $this->naturePivotTable(),
            $this->naturePivotForeignKey(),
            'operation_nature_id',
        )->withTimestamps();
    }

    public function appliesToAllNatures(): bool
    {
        if (! $this->relationLoaded('operationNatures')) {
            $this->loadCount('operationNatures');
        }

        return (int) ($this->operation_natures_count ?? $this->operationNatures->count()) === 0;
    }

    public function scopeGeneralRule($query)
    {
        return $query->whereNull('branch_id');
    }
}
