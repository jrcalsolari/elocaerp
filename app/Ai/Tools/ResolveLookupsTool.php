<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\PartnerLookupResolver;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ResolveLookupsTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerLookupResolver $resolver,
    ) {
        $this->withoutApproval();
    }

    public function description(): Stringable|string
    {
        return 'Resolve nomes de origem, classificação, vendedor responsável e campos extras para IDs do sistema.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $lookups = array_filter([
            'partner_origin' => $request->string('partner_origin'),
            'partner_classification' => $request->string('partner_classification'),
            'commercial_responsible' => $request->string('commercial_responsible'),
        ], fn ($value) => filled($value));

        $customFields = $request->array('custom_fields');

        if ($customFields !== []) {
            $lookups['custom_fields'] = $customFields;
        }

        $result = $this->resolver->resolveFromToolInput($lookups);

        return $this->json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'partner_origin' => $schema->string()->description('Nome da origem/canal'),
            'partner_classification' => $schema->string()->description('Nome da classificação'),
            'commercial_responsible' => $schema->string()->description('Nome do vendedor responsável'),
            'custom_fields' => $schema->object()->description('Mapa label/key => valor para campos extras'),
        ];
    }
}
