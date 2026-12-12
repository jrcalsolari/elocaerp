<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PaymentMethodAgentSchema;
use App\Ai\Tools\PaymentMethods\CreatePaymentMethodTool;
use App\Ai\Tools\PaymentMethods\DeletePaymentMethodTool;
use App\Ai\Tools\PaymentMethods\GetPaymentMethodSchemaTool;
use App\Ai\Tools\PaymentMethods\QueryPaymentMethodsTool;
use App\Ai\Tools\PaymentMethods\UpdatePaymentMethodTool;
use Laravel\Ai\Contracts\Tool;

class PaymentMethodToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetPaymentMethodSchemaTool(app(PaymentMethodAgentSchema::class)),
            new QueryPaymentMethodsTool,
            new CreatePaymentMethodTool,
            new UpdatePaymentMethodTool($context),
            new DeletePaymentMethodTool($context),
        ];
    }
}
