<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\PartnerLookupResolver;
use App\Ai\Support\PartnerPartialUpdateMerger;
use App\Ai\Support\PartnerPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdatePartnerTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerPayloadValidator $validator,
        private readonly PartnerLookupResolver $lookupResolver,
        private readonly PartnerPartialUpdateMerger $partialUpdateMerger,
        private readonly PartnerService $partnerService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza parceiro existente. partner_id vem de LookupPartnersTool (campo partners[].id). '
            .'GetPartnerSchemaTool documenta campos alteráveis e relacionamentos. '
            .'Payload válido gera preview na interface; confirmação é pelo card/botão da UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.update')) {
            return $error;
        }

        $partner = Partner::query()->find((string) $request->string('partner_id'));

        if (! $partner) {
            return $this->json(['error' => 'Parceiro não encontrado.']);
        }

        $payload = $request->array('payload');
        $sources = $request->array('field_sources');

        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
            ]);
        }

        $partial = $resolved['payload'];
        $updatePayload = $this->partialUpdateMerger->build($partner, $partial);
        $addressesBefore = $partner->addresses()->count();

        $validationSnapshot = array_merge($this->partnerAttributesForValidation($partner), $updatePayload);
        $validation = $this->validator->validate($validationSnapshot, $this->context->partnerRole);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $updated = $this->partnerService->update($partner, $updatePayload);
        $updated->load('addresses');

        $warnings = $this->buildWarnings($partial, $updatePayload, $addressesBefore, $updated);

        return $this->json([
            'success' => $warnings === [],
            'partner_id' => $updated->id,
            'name' => $updated->name,
            'applied' => [
                'credit_limit' => $updated->credit_limit,
                'addresses' => $updated->addresses->map(fn ($address) => [
                    'type' => $address->type,
                    'street' => $address->street,
                    'number' => $address->number,
                    'city' => $address->city,
                    'state' => $address->state,
                    'zip_code' => $address->zip_code,
                ])->values()->all(),
            ],
            'warnings' => $warnings,
            'preview' => $this->validator->previewRows($partial, $this->context->partnerRole, $sources),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'partner_id' => $updated->id],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $partial
     * @param  array<string, mixed>  $updatePayload
     * @return array<int, string>
     */
    private function buildWarnings(array $partial, array $updatePayload, int $addressesBefore, Partner $updated): array
    {
        $warnings = [];

        if (array_key_exists('addresses', $partial)) {
            $incomingCount = is_array($partial['addresses']) ? count($partial['addresses']) : 0;
            $addressesAfter = $updated->addresses->count();

            if ($incomingCount > 0 && $addressesAfter <= $addressesBefore) {
                $warnings[] = 'Nenhum endereço novo foi gravado. Informe CEP válido e use LookupCepTool para completar logradouro/cidade.';
            }
        }

        if (array_key_exists('credit_limit', $partial) && (float) $updated->credit_limit !== (float) $partial['credit_limit']) {
            $warnings[] = 'O limite de crédito solicitado não foi persistido como esperado.';
        }

        return $warnings;
    }

    /**
     * @return array<string, mixed>
     */
    private function partnerAttributesForValidation(Partner $partner): array
    {
        $attributes = $partner->getAttributes();

        if ($partner->type instanceof \BackedEnum) {
            $attributes['type'] = $partner->type->value;
        }

        return $attributes;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'partner_id' => $schema->string()->description('UUID do parceiro — obtido via LookupPartnersTool, QueryPartnersTool ou resposta anterior de update/create na conversa')->required(),
            'payload' => $schema->object()->description('Campos a atualizar')->required(),
            'field_sources' => $schema->object()->description('Mapa field => origem'),
        ];
    }
}
