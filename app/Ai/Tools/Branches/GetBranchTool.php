<?php

namespace App\Ai\Tools\Branches;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Branch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetBranchTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega cadastro completo de uma filial por branch_id (UUID). '
            .'Use entities.branch.id da conversa quando o usuário não citar outra filial.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('branches.view')) {
            return $error;
        }

        $branchId = (string) $request->string('branch_id');

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            $stored = $this->context->branchEntity()['id'] ?? null;
            $branchId = is_string($stored) ? $stored : '';
        }

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            return $this->json(['error' => 'branch_id inválido. Use LookupBranchesTool.']);
        }

        $branch = Branch::query()->find($branchId);

        if (! $branch) {
            return $this->json(['error' => 'Filial não encontrada.']);
        }

        return $this->json([
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->name,
                'trade_name' => $branch->trade_name,
                'document' => $branch->document,
                'email' => $branch->email,
                'phone' => $branch->phone,
                'address' => $branch->address,
                'is_main' => $branch->is_main,
                'active' => $branch->active,
                'tax_regime' => $branch->tax_regime?->value ?? $branch->tax_regime,
                'fiscal_environment' => $branch->fiscal_environment,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->string()->description('UUID da filial'),
        ];
    }
}
