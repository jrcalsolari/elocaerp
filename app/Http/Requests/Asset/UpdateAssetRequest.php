<?php

namespace App\Http\Requests\Asset;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Models\Asset;
use App\Services\Asset\AssetService;
use App\Services\Stock\StockLedger;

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
        $assetId = $this->route('asset')?->id;

        return $this->mergeTenantRequiredFields(
            $this->sharedRules($assetId),
            EntityType::Asset,
            FormRequiredScope::Asset,
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->sharedMessages();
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
