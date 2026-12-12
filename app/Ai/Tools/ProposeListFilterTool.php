<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Services\CustomField\CustomFieldService;
use App\Support\Tql\PartnerTqlFields;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeListFilterTool implements Approvable, Tool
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
        return 'Aplica filtro TQL na LISTAGEM DA TELA (altera a tabela visível). '
            .'Use SOMENTE quando o usuário pedir explicitamente para filtrar, refinar ou mostrar na listagem '
            .'(ex.: "filtrar clientes inativos", "aplicar filtro por status", "mostre só os de SP na lista"). '
            .'NÃO use para responder perguntas, contagens ou listar dados no chat — nesses casos use QueryPartnersTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $tql = trim((string) $request->string('tql'));

        if ($tql === '') {
            return $this->json(['error' => 'Informe uma expressão TQL.']);
        }

        $fields = app(CustomFieldService::class)->injectTqlFields('partner', PartnerTqlFields::definitions());
        $allowedKeys = array_keys($fields);

        foreach (preg_split('/\s+AND\s+/i', $tql) as $clause) {
            if (! preg_match('/^([a-zA-Z0-9_]+)\s+/', trim($clause), $matches)) {
                continue;
            }

            $field = $matches[1];

            if (! in_array($field, $allowedKeys, true)) {
                return $this->json([
                    'error' => "Campo TQL inválido: {$field}",
                    'allowed_fields' => $allowedKeys,
                ]);
            }
        }

        return $this->json([
            'tql' => $tql,
            'ui_actions' => [
                ['type' => 'apply_tql', 'tql' => $tql],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tql' => $schema->string()->description('Expressão TQL, ex: status = "active" AND name ~ "silva"')->required(),
        ];
    }
}
