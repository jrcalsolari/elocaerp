<?php

namespace App\Ai\Tools\PaymentMethods;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\PaymentMethods\Concerns\ResolvesPaymentMethods;
use App\Http\Requests\Settings\Concerns\ValidatesPaymentMethodPayload;
use App\Http\Requests\Settings\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdatePaymentMethodTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesPaymentMethods;
    use ValidatesPaymentMethodPayload;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza forma de pagamento. payment_method_id ou name para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.payment_methods.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.payment_methods.update')) {
            return $error;
        }

        $method = $this->resolvePaymentMethod($request, $this->context);

        if (! $method instanceof PaymentMethod) {
            return $method;
        }

        $payload = [];

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        foreach (['type', 'scope', 'auto_confirm'] as $stringField) {
            if ($request->has($stringField) && (string) $request->string($stringField) !== '') {
                $payload[$stringField] = trim((string) $request->string($stringField));
            }
        }

        if ($request->has('financial_account_id') || $request->has('financial_account_name')) {
            $payload['financial_account_id'] = $this->resolveFinancialAccountId($request);
        }

        foreach (['max_installments', 'installment_interval_days', 'first_installment_offset_days'] as $intField) {
            if ($request->has($intField)) {
                $payload[$intField] = (int) $request->integer($intField);
            }
        }

        foreach (['bank_fee', 'operator_fee_percent', 'late_fee_percent', 'interest_percent'] as $numField) {
            if ($request->has($numField)) {
                $payload[$numField] = (float) $request->float($numField);
            }
        }

        foreach (['active', 'available_pdv', 'generates_bank_slip'] as $boolField) {
            if ($request->has($boolField)) {
                $payload[$boolField] = $request->boolean($boolField);
            }
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $rules = $this->paymentMethodRules($method->id, false);
        $formRequest = new UpdatePaymentMethodRequest;
        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $method->update($validator->validated());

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
            'payment_method_id' => $schema->string()->description('UUID da forma de pagamento'),
            'name' => $schema->string()->description('Nome para localizar ou alterar'),
            'type' => $schema->string(),
            'scope' => $schema->string(),
            'financial_account_id' => $schema->string(),
            'financial_account_name' => $schema->string(),
            'max_installments' => $schema->integer(),
            'installment_interval_days' => $schema->integer(),
            'first_installment_offset_days' => $schema->integer(),
            'bank_fee' => $schema->number(),
            'operator_fee_percent' => $schema->number(),
            'late_fee_percent' => $schema->number(),
            'interest_percent' => $schema->number(),
            'auto_confirm' => $schema->string(),
            'available_pdv' => $schema->boolean(),
            'generates_bank_slip' => $schema->boolean(),
            'active' => $schema->boolean(),
        ];
    }
}
