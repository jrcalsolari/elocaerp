<?php

use App\Ai\Catalog\PaymentMethodAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\PaymentMethods\CreatePaymentMethodTool;
use App\Ai\Tools\PaymentMethods\GetPaymentMethodSchemaTool;
use App\Ai\Tools\PaymentMethods\QueryPaymentMethodsTool;
use App\Models\PaymentMethod;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de formas de pagamento usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.payment-methods.index']);

    expect($context->contextKey())->toBe('payment_methods')
        ->and($context->isPaymentMethodContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('payment-methods');
});

test('GetPaymentMethodSchemaTool devolve catálogo', function () {
    $tool = new GetPaymentMethodSchemaTool(app(PaymentMethodAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('payment_methods')
        ->and($payload['modelo']['campos'])->toHaveKeys(['name', 'type', 'active']);
});

test('CreatePaymentMethodTool persiste forma de pagamento', function () {
    $name = 'PIX Teste IA '.substr(uniqid(), -6);

    $tool = new CreatePaymentMethodTool;
    $payload = json_decode((string) $tool->handle(new Request([
        'name' => $name,
        'type' => 'pix',
        'available_pdv' => true,
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(PaymentMethod::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryPaymentMethodsTool lista formas de pagamento', function () {
    PaymentMethod::query()->firstOrCreate(
        ['name' => 'Dinheiro'],
        ['type' => 'cash', 'active' => true],
    );

    $tool = new QueryPaymentMethodsTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
