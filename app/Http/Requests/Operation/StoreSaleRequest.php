<?php

namespace App\Http\Requests\Operation;

use App\Models\CommercialDocument;
use App\Rules\PriceTableInForce;
use App\Support\Commercial\DocumentAmountRules;
use App\Support\Product\QuantityUnitRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'exists:branches,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'due_at' => ['nullable', 'date'],
            'price_table_id' => ['nullable', 'exists:price_tables,id', $this->priceTableInForceRule()],
            'issue_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            // QA2-COM-041: frete e observações internas são gravados (antes o validated() os descartava).
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'payment_terms' => ['nullable', 'string', 'max:30'],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            // QA2-COM-042: a forma vai pelo id até o título.
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.asset_id' => ['nullable', 'exists:assets,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'partner_id' => ['required', 'exists:partners,id'],
            'salesperson_id' => [
                'nullable',
                Rule::exists('partners', 'id')->where('is_representative', true),
            ],
            'sales_channel_id' => ['nullable', 'exists:sales_channels,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $violations = array_merge(
                DocumentAmountRules::discountViolations($this->all()),
                QuantityUnitRule::violations((array) $this->input('items', [])),
            );

            foreach ($violations as $field => $message) {
                $validator->errors()->add($field, $message);
            }

            // QA2-COM-044: o item com bem da frota vende uma unidade (o próprio bem).
            foreach ((array) $this->input('items', []) as $index => $item) {
                if (is_array($item) && filled($item['asset_id'] ?? null) && abs((float) ($item['quantity'] ?? 1) - 1) > 0.000001) {
                    $validator->errors()->add("items.{$index}.quantity", 'Item com bem da frota tem quantidade 1.');
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'partner_id.required' => 'Selecione o cliente.',
            'items.required' => 'Adicione pelo menos um produto.',
            'items.min' => 'Adicione pelo menos um produto.',
            'items.*.product_id.required' => 'Selecione o produto.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'partner_id' => 'cliente',
            'items' => 'produtos',
            'items.*.product_id' => 'produto',
            'items.*.quantity' => 'quantidade',
            'discount' => 'desconto',
            'freight_amount' => 'frete',
            'internal_notes' => 'observações internas',
            'payment_method_id' => 'forma de pagamento',
        ];
    }

    /**
     * Tabela de preço só vale dentro da vigência na data do documento (emissão; hoje quando não informada).
     */
    protected function priceTableInForceRule(): PriceTableInForce
    {
        $document = $this->route('commercialDocument');
        $document = $document instanceof CommercialDocument ? $document : null;
        $referenceDate = $this->input('issue_date') ?: $document?->issue_date?->toDateString();

        return new PriceTableInForce(
            is_string($referenceDate) && strtotime($referenceDate) !== false ? $referenceDate : null,
            $document?->price_table_id,
        );
    }
}
