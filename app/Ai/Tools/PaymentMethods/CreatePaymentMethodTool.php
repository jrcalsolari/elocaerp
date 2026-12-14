<?php

namespace App\Ai\Tools\PaymentMethods;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\PaymentMethods\Concerns\ResolvesPaymentMethods;
use App\Http\Requests\Settings\StorePaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreatePaymentMethodTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesPaymentMethods;

    public function description(): Stringable|string
    {
        return 'Cria forma de pagamento (pede confirmação na interface). Nome deve ser único.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.payment_methods.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.payment_methods.create')) {
            return $error;
        }

        $payload = $this->buildPayload($request);

        $formRequest = new StorePaymentMethodRequest;
        $validator = Validator::make($payload, $formRequest->rules());

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $method = PaymentMethod::query()->create($validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $exception->errors()]);
        }

        return $this->json([
            'success' => true,
            'payment_method_id' => $method->id,
            'name' => $method->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'payment_method_id' => $method->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nome único')->required(),
            'type' => $schema->string()->description('cash|pix|card|bank_slip|transfer|other'),
            'scope' => $schema->string()->description('receivable|payable|both'),
            'financial_account_id' => $schema->string(),
            'financial_account_name' => $schema->string()->description('Nome da conta financeira existente'),
            'max_installments' => $schema->integer(),
            'installment_interval_days' => $schema->integer(),
            'first_installment_offset_days' => $schema->integer(),
            'bank_fee' => $schema->number(),
            'operator_fee_percent' => $schema->number(),
            'late_fee_percent' => $schema->number(),
            'interest_percent' => $schema->number(),
            'auto_confirm' => $schema->string()->description('never|always|receivable|payable'),
            'available_pdv' => $schema->boolean(),
            'generates_bank_slip' => $schema->boolean(),
            'active' => $schema->boolean(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(Request $request): array
    {
        $payload = [
            'name' => trim((string) $request->string('name')),
            'type' => trim((string) $request->string('type')) ?: 'cash',
            'scope' => trim((string) $request->string('scope')) ?: 'both',
            'financial_account_id' => $this->resolveFinancialAccountId($request),
            'auto_confirm' => trim((string) $request->string('auto_confirm')) ?: 'never',
            'active' => $request->has('active') ? $request->boolean('active') : true,
            'available_pdv' => $request->has('available_pdv') ? $request->boolean('available_pdv') : false,
            'generates_bank_slip' => $request->has('generates_bank_slip') ? $request->boolean('generates_bank_slip') : false,
        ];

        foreach (['max_installments', 'installment_interval_days', 'first_installment_offset_days'] as $intField) {
            if ($request->has($intField)) {
                $payload[$intField] = (int) $request->integer($intField);
            }
        }

        foreach (['bank_fee', 'operator_fee_percent', 'late_fee_percent', 'interest_percent'] as $numField) {
            if ($request->has($numField) && (string) $request->string($numField) !== '') {
                $payload[$numField] = (float) $request->float($numField);
            }
        }

        return $payload;
    }
}
