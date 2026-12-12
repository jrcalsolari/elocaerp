<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialTitles\Concerns\ResolvesFinancialTitles;
use App\Http\Requests\Financial\StoreSettlementRequest;
use App\Models\PaymentMethod;
use App\Services\Financial\SettlementService;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SettleFinancialTitleTool implements Approvable, Tool
{
    use InteractsWithApprovals;
    use ResolvesFinancialTitles;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly SettlementService $settlementService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Registra a baixa de um título em aberto (confirmar recebimento ou pagamento). Passe financial_title_id (descrições como "Faturamento ciclo 1" se repetem). payment_method_id é obrigatório (id ou nome da forma, ex.: Transferência); amount omitido usa o saldo remaining_amount. Exige confirmação na UI. Não use para consultar quanto está em aberto.';
    }

    /**
     * Só pede confirmação de uma baixa que vai dar certo: título único e forma de pagamento conhecida.
     * Caso contrário a tool roda sem gravar e devolve o erro para o modelo corrigir os argumentos.
     */
    public function shouldRequestApproval(Request $request): ?Approval
    {
        if (is_string($this->resolveFinancialTitle($request, $this->context))) {
            return null;
        }

        if (self::resolvePaymentMethodId((string) $request->string('payment_method_id')) === null) {
            return null;
        }

        return Approval::required('Aguardando confirmação na interface.');
    }

    /**
     * Aceita o id da forma de pagamento ou o nome dito pelo usuário ("transferência", "pix", "dinheiro").
     */
    public static function resolvePaymentMethodId(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (Str::isUuid($value) && PaymentMethod::query()->whereKey($value)->exists()) {
            return $value;
        }

        $needle = Str::of($value)->ascii()->lower()->trim()->toString();

        return PaymentMethod::query()
            ->where('active', true)
            ->get(['id', 'name', 'type'])
            ->first(function (PaymentMethod $method) use ($needle): bool {
                $name = Str::of($method->name)->ascii()->lower()->toString();
                $type = Str::lower((string) ($method->type instanceof \BackedEnum ? $method->type->value : $method->type));

                return $name === $needle || $type === $needle || str_starts_with($name, $needle) || str_starts_with($needle, $name);
            })?->id;
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.settlements.create')) {
            return $error;
        }

        $resolved = $this->resolveFinancialTitle($request, $this->context);

        if (is_string($resolved)) {
            return $resolved;
        }

        if (! FinancialTitlePermissions::allows($this->user(), 'settle', $resolved->type)) {
            return $this->json(['error' => 'Seu perfil não pode fazer isso neste tipo de título (contas a pagar/receber).']);
        }

        $remaining = max(0, (float) $resolved->amount - (float) $resolved->paid_amount);
        $amount = $request->has('amount')
            ? (float) $request->float('amount')
            : $remaining;

        $payload = [
            'financial_title_id' => $resolved->id,
            'amount' => $amount,
            'settled_at' => $request->has('settled_at')
                ? (string) $request->string('settled_at')
                : now()->toDateString(),
            'payment_method_id' => self::resolvePaymentMethodId((string) $request->string('payment_method_id')) ?? (string) $request->string('payment_method_id'),
            'financial_account_id' => $request->has('financial_account_id')
                ? (string) $request->string('financial_account_id')
                : null,
            'notes' => $request->has('notes') ? (string) $request->string('notes') : null,
        ];

        $validator = Validator::make($payload, (new StoreSettlementRequest)->rules());

        if ($amount > $remaining + 0.0001) {
            return $this->json([
                'error' => 'O valor da baixa não pode ser maior que o saldo em aberto.',
                'remaining_amount' => $remaining,
            ]);
        }

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $settlement = $this->settlementService->settle($resolved, $validator->validated());
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'financial_settlement_id' => $settlement->id,
            'financial_title_id' => $resolved->id,
            'amount' => (float) $settlement->amount,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'financial_title_id' => $resolved->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_title_id' => $schema->string()->description('UUID do título em aberto. Ou description única'),
            'description' => $schema->string()->description('Trecho único da descrição, se não houver id'),
            'amount' => $schema->number()->description('Valor da baixa. Omita para usar remaining_amount'),
            'settled_at' => $schema->string()->description('Data da baixa YYYY-MM-DD. Padrão: hoje'),
            'payment_method_id' => $schema->string()->description('UUID ou nome da forma de pagamento (ex.: Transferência, PIX, Dinheiro)')->required(),
            'financial_account_id' => $schema->string()->description('UUID da conta financeira que recebe ou paga'),
            'notes' => $schema->string()->description('Observação da baixa'),
        ];
    }
}
