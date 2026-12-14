<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Enums\ContractAdjustmentIndex;
use App\Http\Requests\Commercial\Concerns\ValidatesRentalAssetSelection;
use App\Models\CommercialDocument;
use App\Rules\PriceTableInForce;
use App\Services\Commercial\RentalAvailabilityGuard;
use App\Support\Commercial\DocumentAmountRules;
use App\Support\Product\QuantityUnitRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCommercialDocumentRequest extends FormRequest
{
    use ValidatesRentalAssetSelection;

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
            'partner_id' => [
                $this->requiresCustomerAndItems() ? 'required' : 'nullable',
                'exists:partners,id',
            ],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'price_table_id' => ['nullable', 'exists:price_tables,id', $this->priceTableInForceRule()],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            // QA2-COM-037: a validade não pode ser anterior à emissão.
            'valid_until' => array_values(array_filter(['nullable', 'date', $this->validUntilLowerBoundRule()])),
            'issue_date' => ['nullable', 'date'],
            'initial_status' => ['nullable', 'string', 'max:50'],
            'generate_first_invoice' => ['boolean'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'billing_next_due_date' => ['nullable', 'date'],
            'invoice_generate_days_before' => ['nullable', 'integer', 'min:0', 'max:30'],
            'billing_frequency' => ['nullable', 'string', 'in:1 day,7 days,15 days,20 days,1 month,2 months,3 months,6 months,1 year'],
            'billing_repeat_mode' => ['nullable', 'string', 'in:forever,until_date,count'],
            'billing_repeat_until' => ['nullable', 'date', 'required_if:billing_repeat_mode,until_date'],
            'billing_repeat_count' => ['nullable', 'integer', 'min:1', 'max:120', 'required_if:billing_repeat_mode,count'],
            'adjustment_index' => ['nullable', Rule::enum(ContractAdjustmentIndex::class)],
            'adjustment_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'required_if:adjustment_index,fixed'],
            'adjustment_frequency_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'adjustment_base_date' => ['nullable', 'date'],
            'early_termination_penalty_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'late_return_daily_fee' => ['nullable', 'numeric', 'min:0'],
            'billing_email_mode' => ['nullable', 'string', 'in:none,reminder_and_boleto,reminder_only'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'surcharge_amount' => ['nullable', 'numeric', 'min:0'],
            'delivery_scheduled_date' => ['nullable', 'date'],
            'delivery_scheduled_time' => ['nullable', 'string', 'max:5'],
            'pickup_scheduled_date' => ['nullable', 'date'],
            'pickup_scheduled_time' => ['nullable', 'string', 'max:5'],
            'delivery_address_detail' => ['nullable', 'array'],
            'delivery_address_detail.zip_code' => ['nullable', 'string', 'max:10'],
            'delivery_address_detail.street' => ['nullable', 'string', 'max:255'],
            'delivery_address_detail.number' => ['nullable', 'string', 'max:30'],
            'delivery_address_detail.complement' => ['nullable', 'string', 'max:100'],
            'delivery_address_detail.neighborhood' => ['nullable', 'string', 'max:100'],
            'delivery_address_detail.city' => ['nullable', 'string', 'max:100'],
            'delivery_address_detail.state' => ['nullable', 'string', 'max:2'],
            'pickup_address_detail' => ['nullable', 'array'],
            'pickup_address_detail.zip_code' => ['nullable', 'string', 'max:10'],
            'pickup_address_detail.street' => ['nullable', 'string', 'max:255'],
            'pickup_address_detail.number' => ['nullable', 'string', 'max:30'],
            'pickup_address_detail.complement' => ['nullable', 'string', 'max:100'],
            'pickup_address_detail.neighborhood' => ['nullable', 'string', 'max:100'],
            'pickup_address_detail.city' => ['nullable', 'string', 'max:100'],
            'pickup_address_detail.state' => ['nullable', 'string', 'max:2'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'carrier_id' => ['nullable', 'exists:partners,id'],
            'salesperson_id' => [
                'nullable',
                Rule::exists('partners', 'id')->where('is_representative', true),
            ],
            'sales_channel_id' => ['nullable', 'exists:sales_channels,id'],
            'intro_text' => ['nullable', 'string'],
            'internal_notes' => ['nullable', 'string'],
            'payment_terms' => ['nullable', 'string', 'max:30'],
            'installments_count' => ['nullable', 'integer', 'min:1'],
            'inform_delivery_address' => ['boolean'],
            'notes' => ['nullable', 'string'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'usage_location' => ['nullable', 'string', 'max:500'],
            'return_location' => ['nullable', 'string', 'max:500'],
            'usage_partner_address_id' => ['nullable'],
            'delivery_partner_address_id' => ['nullable'],
            'return_partner_address_id' => ['nullable'],
            'recurrence_cycle_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'guarantee_notes' => ['nullable', 'string'],
            'additional_services' => ['nullable', 'string'],
            'additional_service_amount' => ['nullable', 'numeric', 'min:0'],
            'service_activity_id' => ['nullable', 'exists:service_activities,id', 'required_with:additional_service_amount'],
            'operation_type' => ['nullable', 'string', 'in:rental,comodato,demo,transfer'],
            'usage_location_ibge' => ['nullable', 'string', 'max:7'],
            'commitment_number' => ['nullable', 'string', 'max:50'],
            'public_process_number' => ['nullable', 'string', 'max:50'],
            'public_contract_number' => ['nullable', 'string', 'max:50'],
            'purchase_order_number' => ['nullable', 'string', 'max:50'],
            'coproperty_cib' => ['nullable', 'string', 'max:30'],
            'labor_assignment' => ['boolean'],
            'presencial_dispensa_licitacao' => ['boolean'],
            'allocation_mode' => ['nullable', 'string', 'max:50'],
            'requires_approval' => ['boolean'],
            'generate_contract' => ['boolean'],
            'request_signature' => ['boolean'],
            'create_separation' => ['boolean'],
            'items' => $this->requiresCustomerAndItems()
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'],
            'items.*.product_id' => $this->requiresCustomerAndItems()
                ? ['required', 'exists:products,id']
                : ['nullable', 'exists:products,id'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.is_service' => ['boolean'],
            'items.*.commercial_intent' => ['nullable', 'string', 'in:sale,rental,service'],
            'items.*.asset_id' => ['nullable', 'exists:assets,id'],
            'items.*.asset_ids' => ['nullable', 'array'],
            'items.*.asset_ids.*' => ['nullable', 'exists:assets,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $this->validateRentalAssetSelection($validator, $this->all());
            $this->validateDocumentAmounts($validator);
            $this->validateRentalAvailability($validator);
        });
    }

    /**
     * QA2-COM-032: desconto até o subtotal. QA2-X-012: unidade inteira não aceita quantidade fracionada.
     */
    protected function validateDocumentAmounts($validator): void
    {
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
    }

    /**
     * QA2-COM-017 / RN-DSP-09 (política estrita): quantidade acima do saldo livre no período é recusada por item.
     * A regra mora no RentalAvailabilityGuard, chamado também pelo RentalService (QA2-COM-022: todos os caminhos);
     * aqui ela só antecipa o erro no campo da tela.
     */
    protected function validateRentalAvailability($validator): void
    {
        if (! $this->routeIs('commercial.rentals.store', 'commercial.rentals.update') || $validator->errors()->isNotEmpty()) {
            return;
        }

        $document = $this->route('commercialDocument');

        $violations = app(RentalAvailabilityGuard::class)->violationsFor(
            $this->all(),
            $document instanceof CommercialDocument ? $document : null,
        );

        foreach ($violations as $field => $message) {
            $validator->errors()->add($field, $message);
        }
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
            'adjustment_percent.required_if' => 'Informe o percentual quando o reajuste é fixo.',
            'valid_until.after_or_equal' => 'A validade não pode ser anterior à data de emissão.',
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
            'adjustment_index' => 'índice de reajuste',
            'adjustment_percent' => 'percentual de reajuste',
            'adjustment_frequency_months' => 'periodicidade do reajuste',
            'adjustment_base_date' => 'data-base do reajuste',
            'early_termination_penalty_percent' => 'multa rescisória',
            'late_return_daily_fee' => 'multa diária por atraso na devolução',
        ];
    }

    /**
     * Percentual só vale para reajuste fixo (para índices é gravado ao aplicar); sem índice, sem reajuste nenhum.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('adjustment_index')) {
            return;
        }

        $index = (string) $this->input('adjustment_index');

        if ($index !== ContractAdjustmentIndex::Fixed->value) {
            $this->merge(['adjustment_percent' => null]);
        }

        if ($index === '') {
            $this->merge(['adjustment_index' => null, 'adjustment_frequency_months' => null, 'adjustment_base_date' => null]);
        }
    }

    protected function requiresCustomerAndItems(): bool
    {
        // QA2-COM-027 / RN-AUD-06: a API v1 grava locação com as mesmas exigências da tela.
        if ($this->routeIs('api.commercial-documents.store') && $this->input('type') === CommercialDocumentType::Rental->value) {
            return true;
        }

        return $this->routeIs(
            'commercial.quotations.store',
            'commercial.quotations.update',
            'commercial.rentals.store',
            'commercial.rentals.update',
        );
    }

    /**
     * QA2-COM-037: a validade não pode ser anterior à emissão. Sem emissão no payload vale a gravada no documento
     * (edição) ou hoje (criação, em que o serviço grava a emissão de hoje).
     */
    protected function validUntilLowerBoundRule(): ?string
    {
        if (filled($this->input('issue_date'))) {
            return 'after_or_equal:issue_date';
        }

        $document = $this->route('commercialDocument');

        if ($document instanceof CommercialDocument) {
            return $document->issue_date !== null ? 'after_or_equal:'.$document->issue_date->toDateString() : null;
        }

        return 'after_or_equal:today';
    }

    /**
     * Tabela de preço só vale dentro da vigência na data do documento (emissão; hoje quando não informada).
     */
    protected function priceTableInForceRule(): PriceTableInForce
    {
        $document = $this->route('commercialDocument');
        $document = $document instanceof CommercialDocument ? $document : null;
        // Mesma data que o formulário usa no seletor (QA2-COM-020): na locação, o início; nos demais, a emissão.
        $referenceDate = $this->routeIs('commercial.rentals.*')
            ? ($this->input('start_date') ?: $document?->start_date?->toDateString() ?: $this->input('issue_date'))
            : null;
        $referenceDate = $referenceDate ?: $this->input('issue_date') ?: $document?->issue_date?->toDateString();

        return new PriceTableInForce(
            is_string($referenceDate) && strtotime($referenceDate) !== false ? $referenceDate : null,
            $document?->price_table_id,
        );
    }
}
