<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Services\Integrations\ViaCepService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

class LookupCepTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->withoutApproval();
    }

    public function description(): Stringable|string
    {
        return 'Consulta endereço por CEP (ViaCEP). Retorna logradouro, bairro, cidade, UF e complemento. '
            .'Parceiros: addresses[] (GetPartnerSchemaTool). Filiais: objeto address (GetBranchSchemaTool).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermissionAny(['partners.view', 'branches.manage'])) {
            return $error;
        }

        $cep = preg_replace('/\D/', '', (string) $request->string('cep')) ?? '';

        if (strlen($cep) !== 8) {
            return $this->json(['error' => 'Informe um CEP válido com 8 dígitos.']);
        }

        try {
            $result = app(ViaCepService::class)->lookup($cep);
        } catch (RuntimeException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        if ($result === null) {
            return $this->json(['error' => 'CEP não encontrado.']);
        }

        return $this->json(['source' => 'viacep', 'data' => $result]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'cep' => $schema->string()->description('CEP com ou sem máscara')->required(),
        ];
    }
}
