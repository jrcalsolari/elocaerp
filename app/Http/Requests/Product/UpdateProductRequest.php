<?php

namespace App\Http\Requests\Product;

use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Http\Requests\Product\Concerns\ValidatesSellableFiscalData;
use App\Models\Product;
use App\Rules\UniqueProductGtin;
use App\Rules\UniqueProductSku;
use App\Rules\UniqueProductVariantSku;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    use MergesTenantRequiredFields;
    use ValidatesSellableFiscalData;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        $rules = (new StoreProductRequest)->baseRules();
        $rules['name'] = ['sometimes', 'required', 'string', 'max:255'];
        $rules['control_mode'] = ['sometimes', Rule::enum(ControlMode::class)];
        $rules['sku'] = ['nullable', 'string', 'max:50', new UniqueProductSku(false, $product?->id)];
        $rules['gtin'] = ['nullable', 'string', 'max:14', new UniqueProductGtin($product?->id)];
        $rules['variants.*.sku'] = ['nullable', 'string', 'max:50', new UniqueProductVariantSku];

        return $this->mergeTenantRequiredFields(
            $rules,
            EntityType::Product,
            FormRequiredScope::Product,
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome do produto é obrigatório.',
        ];
    }

    public function withValidator($validator): void
    {
        $this->validateSellableFiscalData($validator);
    }
}
