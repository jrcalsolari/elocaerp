<?php

namespace App\Ai\Tools;

use App\Ai\Catalog\PartnerAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPartnerSchemaTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    private const SECTIONS = [
        'all',
        'database',
        'cadastro',
        'relacionamentos',
        'consulta',
        'tools',
        'rules',
        'identificacao',
    ];

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerAgentSchema $schema,
    ) {
        $this->withoutApproval();
    }

    public function description(): Stringable|string
    {
        return 'Schema oficial do domínio parceiros — campos, enums, relacionamentos, fluxos e exemplos de payload. '
            .'section=all inclui database_graph (FKs e comentários DB). '
            .'Seções: all, database, cadastro, relacionamentos, consulta, tools, rules, identificacao. '
            .'Referência para CreatePartnerTool, UpdatePartnerTool e montagem de addresses[], contacts[] e flags is_*.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $section = strtolower(trim((string) ($request->all()['section'] ?? 'all')));

        if (! in_array($section, self::SECTIONS, true)) {
            return $this->json([
                'error' => 'Seção inválida.',
                'allowed_sections' => self::SECTIONS,
            ]);
        }

        $depth = isset($request->all()['depth']) ? (int) $request->all()['depth'] : null;
        $rootTable = isset($request->all()['root_table'])
            ? trim((string) $request->all()['root_table'])
            : null;

        if ($depth !== null) {
            $depth = min(max($depth, 0), (int) config('schema_comments.graph.max_depth_cap', 4));
        }

        $payload = $this->schema->section(
            $this->context->partnerRole,
            $section,
            $depth,
            $rootTable !== '' ? $rootTable : null,
        );

        if (in_array($section, ['all', 'identificacao'], true)) {
            $payload['conversation_entities'] = $this->context->context['entities'] ?? [];
        }

        return $this->json([
            'section' => $section,
            'schema' => $payload,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'section' => $schema->string()
                ->description('all (padrão), database, cadastro, relacionamentos, consulta, tools, rules ou identificacao')
                ->enum(self::SECTIONS),
            'depth' => $schema->integer()
                ->description('Profundidade do grafo FK (1-4, opcional)'),
            'root_table' => $schema->string()
                ->description('Tabela raiz do grafo (padrão: partners)'),
        ];
    }
}
