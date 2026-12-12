<?php

namespace App\Http\Requests\Operation;

use App\Models\Product;
use App\Support\ProductStockRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreShipmentRequest extends FormRequest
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
            'commercial_document_id' => ['required', 'exists:commercial_documents,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'carrier_id' => ['nullable', 'exists:partners,id'],
            'status' => ['nullable', 'string', 'max:50'],
            'scheduled_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.asset_id' => ['nullable', 'exists:assets,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'commercial_document_id.required' => 'Selecione a locação do envio.',
            'commercial_document_id.exists' => 'A locação informada não foi encontrada.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = $this->input('items', []);

            if (! is_array($items)) {
                return;
            }

            $productIds = collect($items)->pluck('product_id')->filter()->unique()->values()->all();

            if ($productIds === []) {
                return;
            }

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->get(['id', 'control_mode', 'rental_enabled', 'is_service', 'tracks_stock'])
                ->keyBy('id');

            $requiresWarehouse = false;

            foreach ($items as $index => $item) {
                $product = $products->get($item['product_id'] ?? null);

                if ($product === null) {
                    continue;
                }

                if (ProductStockRules::hasRentalFleet($product)) {
                    if (empty($item['asset_id'])) {
                        $validator->errors()->add(
                            "items.{$index}.asset_id",
                            'Selecione o bem seriado para envio.',
                        );
                    }

                    continue;
                }

                if (ProductStockRules::preventsNegativeShipmentStock($product)) {
                    $requiresWarehouse = true;
                }
            }

            if ($requiresWarehouse && empty($this->input('warehouse_id'))) {
                $validator->errors()->add(
                    'warehouse_id',
                    'Selecione o depósito de origem para produtos com controle de estoque.',
                );
            }
        });
    }
}
