<?php

namespace App\Http\Requests\Product;

use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Http\Requests\Product\Concerns\ValidatesSellableFiscalData;
use App\Rules\UniqueProductGtin;
use App\Rules\UniqueProductSku;
use App\Rules\UniqueProductVariantSku;
use App\Services\Fiscal\TaxSituationCodeCache;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    use MergesTenantRequiredFields;
    use ValidatesSellableFiscalData;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_service' => false,
            'sale_enabled' => $this->exists('sale_enabled')
                ? $this->boolean('sale_enabled')
                : CompanyModules::has(CompanyModuleCatalog::MODULE_SALES),
        ]);

        if (! $this->exists('rental_enabled') && ! CompanyModules::has(CompanyModuleCatalog::MODULE_RENTALS)) {
            $this->merge(['rental_enabled' => false]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->mergeTenantRequiredFields(
            $this->baseRules(),
            EntityType::Product,
            FormRequiredScope::Product,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function baseRules(): array
    {
        $productControlModes = array_values(array_filter(
            ControlMode::cases(),
            fn (ControlMode $mode) => $mode !== ControlMode::Service,
        ));

        return [
            'sku' => ['nullable', 'string', 'max:50', new UniqueProductSku(false)],
            'gtin' => ['nullable', 'string', 'max:14', new UniqueProductGtin],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'control_mode' => ['required', Rule::enum(ControlMode::class)->only($productControlModes)],
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'default_tax_group_id' => ['nullable', 'exists:tax_groups,id'],
            'status' => ['nullable', 'string', 'max:50'],
            'unit' => ['nullable', 'string', 'max:10', Rule::exists('product_units', 'code')->where('active', true)],
            'sale_unit' => ['nullable', 'string', 'max:10', Rule::exists('product_units', 'code')->where('active', true)],
            'unit_conversion_factor' => ['nullable', 'numeric', 'min:0'],
            'ncm_id' => ['nullable', 'uuid', 'exists:ncms,id'],
            'cest' => ['nullable', 'string', 'max:7'],
            'origin' => ['nullable', 'string', Rule::in(app(TaxSituationCodeCache::class)->codesFor('origin'))],
            'fci' => ['nullable', 'string', 'max:36'],
            'tax_benefit_code' => ['nullable', 'string', 'max:20'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'length' => ['nullable', 'numeric', 'min:0'],
            'stock_min' => ['nullable', 'numeric', 'min:0'],
            'stock_max' => ['nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'accessory_cost' => ['nullable', 'numeric', 'min:0'],
            'other_costs' => ['nullable', 'numeric', 'min:0'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_service' => ['boolean'],
            'tracks_stock' => ['boolean'],
            'field_catalog' => ['sometimes', 'boolean'],
            'enable_nf' => ['boolean'],
            'has_variations' => ['boolean'],
            'has_composition' => ['boolean'],
            'sold_separately' => ['boolean'],
            'pdv_enabled' => ['boolean'],
            'rental_enabled' => ['boolean'],
            'sale_enabled' => ['boolean'],
            'custom_fields' => ['nullable', 'array'],
            'variants' => ['nullable', 'array'],
            'variants.*.sku' => ['nullable', 'string', 'max:50', new UniqueProductVariantSku],
            'variants.*.name' => ['nullable', 'string', 'max:255'],
            'variants.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.active' => ['boolean'],
            'suppliers' => ['nullable', 'array'],
            'suppliers.*.partner_id' => ['nullable', 'exists:partners,id'],
            'suppliers.*.supplier_sku' => ['nullable', 'string', 'max:100'],
            'suppliers.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'suppliers.*.lead_time_days' => ['nullable', 'integer', 'min:0'],
            'suppliers.*.is_primary' => ['boolean'],
            'bom_items' => ['nullable', 'array'],
            'bom_items.*.component_product_id' => ['nullable', 'exists:products,id'],
            'bom_items.*.quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'bom_items.*.unit' => ['nullable', 'string', 'max:10', Rule::exists('product_units', 'code')->where('active', true)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome do produto é obrigatório.',
            'origin.in' => 'Selecione uma origem da mercadoria válida (Tabela A da NF-e, códigos 0 a 8).',
            'control_mode.required' => 'O modo de controle é obrigatório.',
            'category_id.exists' => 'Categoria inválida.',
            'sale_price.min' => 'O preço de venda não pode ser negativo.',
            'cost_price.numeric' => 'O custo deve ser numérico.',
            'unit.max' => 'Unidade inválida.',
            'unit.exists' => 'Selecione uma unidade cadastrada em Configurações.',
            'sale_unit.exists' => 'Selecione uma unidade de venda cadastrada em Configurações.',
            'bom_items.*.unit.exists' => 'Unidade do componente inválida.',
            'variants.*.name.required_with' => 'Informe o nome da variação.',
            'sku.unique' => 'Já existe produto cadastrado com este SKU.',
            'gtin.unique' => 'Já existe produto cadastrado com este GTIN/EAN.',
            'suppliers.*.partner_id.required_with' => 'Selecione o fornecedor.',
        ];
    }

    public function withValidator($validator): void
    {
        $this->validateSellableFiscalData($validator);

        $validator->after(function ($validator): void {
            if ($this->boolean('field_catalog') && ! $this->boolean('tracks_stock')) {
                $validator->errors()->add('field_catalog', 'Somente produtos com controle de estoque entram no catálogo Field.');
            }

            $skus = collect($this->input('variants', []))
                ->pluck('sku')
                ->filter()
                ->map(fn ($sku) => UniqueKeyNormalizer::normalizeSku((string) $sku))
                ->filter();

            if ($skus->count() !== $skus->unique()->count()) {
                $validator->errors()->add('variants', 'SKU de variação duplicado no formulário.');
            }
        });
    }
}
