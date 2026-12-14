<?php

namespace App\Http\Requests\Asset;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Models\Asset;
use App\Services\Asset\AssetService;
use App\Services\Stock\StockLedger;
use Illuminate\Validation\Rule;

class UpdateAssetRequest extends BaseAssetRequest
{
    use MergesTenantRequiredFields;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $asset = $this->route('asset');
        $rules = $this->mergeTenantRequiredFields(
            $this->sharedRules($asset?->id),
            EntityType::Asset,
            FormRequiredScope::Asset,
        );

        // QA2-COM-053 (RN-AUD-03): a situação só muda pelas ações de situação (máquina de estados, com movimento).
        $rules['status'] = ['nullable', 'string', Rule::in(array_filter([(string) ($asset?->status ?? '')]))];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge($this->sharedMessages(), [
            'status.in' => 'A situação do bem não muda pelo Editar: use as ações de situação do bem.',
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            /** @var Asset|null $asset */
            $asset = $this->route('asset');

            if (! $asset) {
                return;
            }

            if (! app(StockLedger::class)->hasLedgerHistory($asset)) {
                return;
            }

            foreach (['warehouse_id', 'branch_id'] as $field) {
                if (! $this->has($field)) {
                    continue;
                }

                if ((string) $this->input($field) !== (string) $asset->{$field}) {
                    $validator->errors()->add(
                        $field,
                        'Depósito e filial só podem ser alterados enquanto o bem não teve movimentação. Use transferência.'
                    );
                }
            }

            try {
                app(AssetService::class)->assertLocationEditable($asset, $this->all());
            } catch (\InvalidArgumentException $e) {
                $validator->errors()->add('warehouse_id', $e->getMessage());
            }
        });
    }
}
