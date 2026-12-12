<?php

namespace App\Services\Financial;

use App\Models\FinancialTitle;
use App\Services\CustomField\CustomFieldService;

class FinancialTitleService
{
    public function __construct(
        private readonly FinancialTitleStatusService $titleStatus,
        private readonly CustomFieldService $customFields,
    ) {}

    public function create(array $data): FinancialTitle
    {
        if (! isset($data['status'])) {
            $data['status'] = $this->titleStatus->defaultStatusKey();
        }

        $data = $this->normalizeOptionalAmountFields($data);

        $customFieldValues = $data['custom_fields'] ?? [];
        unset($data['custom_fields']);

        $title = FinancialTitle::query()->create($data);

        if (is_array($customFieldValues) && $customFieldValues !== []) {
            $this->customFields->saveValues('financial_title', $title->id, $customFieldValues);
            $title->update(['custom_fields' => $customFieldValues]);
        }

        return $title->refresh();
    }

    public function update(FinancialTitle $title, array $data): FinancialTitle
    {
        if ($this->titleStatus->blocksEditing($title->status)) {
            throw new \InvalidArgumentException('Título não pode ser editado nesta situação.');
        }

        $data = $this->normalizeOptionalAmountFields($data);

        $customFieldValues = $data['custom_fields'] ?? null;
        unset($data['custom_fields']);

        $title->update($data);

        if (is_array($customFieldValues)) {
            $mergedCustomFields = array_merge($title->custom_fields ?? [], $customFieldValues);
            $this->customFields->saveValues('financial_title', $title->id, $customFieldValues);
            $title->update(['custom_fields' => $mergedCustomFields]);
        }

        return $title->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeOptionalAmountFields(array $data): array
    {
        foreach (['gross_amount', 'withholding_amount', 'interest_amount', 'discount_amount'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            if ($data[$field] === '' || $data[$field] === null) {
                unset($data[$field]);
            }
        }

        return $data;
    }
}
