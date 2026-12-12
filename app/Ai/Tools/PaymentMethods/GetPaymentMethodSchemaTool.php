<?php

namespace App\Ai\Tools\PaymentMethods;

use App\Ai\Catalog\PaymentMethodAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPaymentMethodSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly PaymentMethodAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de formas de pagamento.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.payment_methods.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
