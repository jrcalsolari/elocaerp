<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\PartnerLookupResolver;
use App\Ai\Support\PartnerPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Services\Partner\PartnerService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreatePartnerTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerPayloadValidator $validator,
        private readonly PartnerLookupResolver $lookupResolver,
        private readonly PartnerService $partnerService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra parceiro novo (cliente, fornecedor, etc.). '
            .'Consulte GetPartnerSchemaTool para estrutura do payload. LookupPartnersTool(documento) detecta duplicata — se count>=1, use UpdatePartnerTool. '
            .'LookupCnpjTool e LookupCepTool enriquecem dados externos. Payload inválido ou documento duplicado retorna erro imediato. '
            .'Payload válido gera preview na interface; confirmação é pelo card/botão da UI, não pelo chat.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->mustExecuteImmediately($request)) {
            return null;
        }

        return $this->approvalRequirement ?? Approval::required();
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.create')) {
            return $error;
        }

        $prepared = $this->preparePayload($request);

        if (isset($prepared['error'])) {
            return $this->json($prepared);
        }

        $payload = $prepared['payload'];
        $sources = $prepared['sources'];

        if ($blocker = $this->createBlocker($payload)) {
            return $this->json($blocker);
        }

        $validation = $this->validator->validate($payload, $this->context->partnerRole);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $partner = $this->partnerService->create($validation['payload']);

        return $this->json([
            'success' => true,
            'partner_id' => $partner->id,
            'name' => $partner->name,
            'preview' => $this->validator->previewRows($validation['payload'], $this->context->partnerRole, $sources),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'partner_id' => $partner->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados completos do parceiro')->required(),
            'field_sources' => $schema->object()->description('Mapa field => origem (receitaws, usuario, tela)'),
        ];
    }

    /**
     * Bloqueios que impedem confirmação na UI — a tool executa na hora e devolve erro ao agente.
     */
    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('partners.create')) {
            return true;
        }

        $prepared = $this->preparePayload($request);

        if (isset($prepared['error'])) {
            return true;
        }

        if ($this->createBlocker($prepared['payload']) !== null) {
            return true;
        }

        $validation = $this->validator->validate($prepared['payload'], $this->context->partnerRole);

        return ! $validation['valid'];
    }

    /**
     * @return array{payload: array<string, mixed>, sources: array<string, mixed>}|array{error: string, unresolved?: array<int, string>}
     */
    private function preparePayload(Request $request): array
    {
        $payload = $request->array('payload');
        $sources = $request->array('field_sources');

        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return [
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
                'unresolved' => $resolved['unresolved'],
            ];
        }

        return [
            'payload' => $this->partnerService->prepareForStorage(
                $this->mergeReceitaAddress($resolved['payload']),
            ),
            'sources' => is_array($sources) ? $sources : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function createBlocker(array $payload): ?array
    {
        if (! ($payload['document'] ?? null)) {
            return null;
        }

        $duplicate = $this->partnerService->findExistingByDocument($payload['document']);

        if (! $duplicate) {
            return null;
        }

        return [
            'error' => 'Já existe parceiro com este documento.',
            'existing_partner_id' => $duplicate->id,
            'existing_partner_name' => $duplicate->name,
            'suggestion' => 'Use LookupPartnersTool para confirmar e UpdatePartnerTool para alterar o cadastro existente.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mergeReceitaAddress(array $payload): array
    {
        if (isset($payload['address']) && is_array($payload['address']) && empty($payload['addresses'])) {
            $payload['addresses'] = [[
                ...$payload['address'],
                'is_primary' => true,
            ]];
            unset($payload['address']);
        }

        return $payload;
    }
}
