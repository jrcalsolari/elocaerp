<?php

namespace App\Ai\Tools\PaymentMethods;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\PaymentMethods\Concerns\ResolvesPaymentMethods;
use App\Models\PaymentMethod;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeletePaymentMethodTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesPaymentMethods;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui forma de pagamento. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.payment_methods.delete')) {
            return $error;
        }

        $method = $this->resolvePaymentMethod($request, $this->context);

        if (! $method instanceof PaymentMethod) {
            return $method;
        }

        $name = $method->name;
        $methodId = $method->id;
        $method->delete();

        return $this->json([
            'success' => true,
            'payment_method_id' => $methodId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payment_method_id' => $schema->string()->description('UUID da forma de pagamento'),
            'name' => $schema->string()->description('Nome alternativo para localizar'),
        ];
    }
}
