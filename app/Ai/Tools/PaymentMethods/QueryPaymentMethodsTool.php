<?php

namespace App\Ai\Tools\PaymentMethods;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PaymentMethod;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryPaymentMethodsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista formas de pagamento cadastradas.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.payment_methods.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = PaymentMethod::query()->orderBy('name');

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $methods = $query->limit(25)->get(['id', 'name', 'type', 'scope', 'active']);

        return $this->json([
            'total' => $methods->count(),
            'payment_methods' => $methods->map(fn (PaymentMethod $method) => [
                'id' => $method->id,
                'name' => $method->name,
                'type' => $method->type,
                'scope' => $method->scope,
                'active' => (bool) $method->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome'),
        ];
    }
}
