<?php

namespace App\Http\Requests\Product\Concerns;

use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;
use Illuminate\Validation\Validator;

trait ValidatesSellableFiscalData
{
    protected function validateSellableFiscalData(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->merchandiseSaleRequiresFiscalData()) {
                return;
            }

            if (! $this->filled('ncm_id')) {
                $validator->errors()->add('ncm_id', 'Informe o NCM para vender este produto.');
            }

            if (! $this->filled('origin')) {
                $validator->errors()->add('origin', 'Informe a origem da mercadoria (0 a 8).');
            }

            if (! $this->filled('default_tax_group_id')) {
                $validator->errors()->add('default_tax_group_id', 'Informe o grupo tributário para vender este produto.');
            }
        });
    }

    protected function merchandiseSaleRequiresFiscalData(): bool
    {
        if (! CompanyModules::has([CompanyModuleCatalog::MODULE_NFE, CompanyModuleCatalog::MODULE_NFCE])) {
            return false;
        }

        if ($this->route('product') && ! $this->exists('sale_enabled') && ! $this->exists('pdv_enabled')) {
            return false;
        }

        return $this->boolean('sale_enabled') || $this->boolean('pdv_enabled');
    }
}
