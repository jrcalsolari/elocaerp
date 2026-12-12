<?php

namespace App\Models;

use App\Support\Fiscal\TaxRuleResolver;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TaxGroup extends Model
{
    protected $fillable = [
        'name',
        'is_default',
        'description',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function icmsRules(): HasMany
    {
        return $this->hasMany(TaxGroupIcmsRule::class);
    }

    public function ipiRules(): HasMany
    {
        return $this->hasMany(TaxGroupIpiRule::class);
    }

    public function pisRules(): HasMany
    {
        return $this->hasMany(TaxGroupPisRule::class);
    }

    public function cofinsRules(): HasMany
    {
        return $this->hasMany(TaxGroupCofinsRule::class);
    }

    public function ibsCbsRules(): HasMany
    {
        return $this->hasMany(TaxGroupIbsCbsRule::class);
    }

    public function ipiRule(): HasOne
    {
        return $this->hasOne(TaxGroupIpiRule::class)->generalRule();
    }

    public function pisRule(): HasOne
    {
        return $this->hasOne(TaxGroupPisRule::class)->generalRule();
    }

    public function cofinsRule(): HasOne
    {
        return $this->hasOne(TaxGroupCofinsRule::class)->generalRule();
    }

    public function ibsCbsRule(): HasOne
    {
        return $this->hasOne(TaxGroupIbsCbsRule::class)->generalRule();
    }

    public function operationNatures(): HasMany
    {
        return $this->hasMany(OperationNature::class);
    }

    public function resolveIpiRule(?string $branchId, ?string $operationNatureId): ?TaxGroupIpiRule
    {
        $this->loadMissing(['ipiRules.operationNatures']);

        return TaxRuleResolver::resolve($this->ipiRules, $branchId, $operationNatureId);
    }

    public function resolvePisRule(?string $branchId, ?string $operationNatureId): ?TaxGroupPisRule
    {
        $this->loadMissing(['pisRules.operationNatures']);

        return TaxRuleResolver::resolve($this->pisRules, $branchId, $operationNatureId);
    }

    public function resolveCofinsRule(?string $branchId, ?string $operationNatureId): ?TaxGroupCofinsRule
    {
        $this->loadMissing(['cofinsRules.operationNatures']);

        return TaxRuleResolver::resolve($this->cofinsRules, $branchId, $operationNatureId);
    }

    public function resolveIbsCbsRule(?string $branchId, ?string $operationNatureId): ?TaxGroupIbsCbsRule
    {
        $this->loadMissing(['ibsCbsRules.operationNatures']);

        return TaxRuleResolver::resolve($this->ibsCbsRules, $branchId, $operationNatureId);
    }
}
