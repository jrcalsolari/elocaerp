<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Services\Integrations\ReceitaWsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

class LookupCnpjTool implements Approvable, Tool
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
        return 'Consulta CNPJ na ReceitaWS. Retorna razão social, nome fantasia, contatos, endereço sede e indicadores fiscais. '
            .'Parâmetro cnpj: 14 dígitos (com ou sem máscara). CNPJ falado incompleto ou ambíguo ("mil ao contrário" = /0001-XX) exige confirmação dos 14 dígitos antes de consultar. '
            .'Para parceiros: GetPartnerSchemaTool (addresses[]). Para filiais: GetBranchSchemaTool (objeto address).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermissionAny(['partners.view', 'branches.manage'])) {
            return $error;
        }

        $cnpj = preg_replace('/\D/', '', (string) $request->string('cnpj')) ?? '';

        if (strlen($cnpj) !== 14) {
            return $this->json(['error' => 'Informe um CNPJ válido com 14 dígitos.']);
        }

        try {
            $result = app(ReceitaWsService::class)->lookup($cnpj);
        } catch (RuntimeException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        if ($result === null) {
            return $this->json(['error' => 'CNPJ não encontrado na ReceitaWS.']);
        }

        return $this->json(['source' => 'receitaws', 'data' => $result]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'cnpj' => $schema->string()->description('CNPJ com 14 dígitos, com ou sem máscara (ex.: 27941003000186 ou 27.941.003/0001-86)')->required(),
        ];
    }
}
