<?php

namespace App\Ai\Tools;

use App\Ai\Catalog\PartnerFieldCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Enums\EntityType;
use App\Models\Partner;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPartnerProfileTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerFieldCatalog $catalog,
    ) {
        $this->withoutApproval();
    }

    public function description(): Stringable|string
    {
        return 'Retorna o cadastro completo de um parceiro com rótulos legíveis. partner_id deve ser UUID — use LookupPartnersTool antes se só tiver nome/documento.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $partner = Partner::query()
            ->with(['contacts', 'addresses', 'bankAccounts', 'partnerOrigin', 'partnerClassification', 'commercialResponsible'])
            ->find((string) $request->string('partner_id'));

        if (! $partner) {
            return $this->json(['error' => 'Parceiro não encontrado.']);
        }

        $profile = [
            'id' => $partner->id,
            'name' => $partner->name,
            'legal_name' => $partner->legal_name,
            'trade_name' => $partner->trade_name,
            'document' => $partner->document,
            'email' => $partner->email,
            'phone' => $partner->phone,
            'status' => $partner->status,
            'status_label' => StatusDefinitionJoin::labelFor(EntityType::Partner, $partner->status),
            'type' => $partner->type?->value ?? $partner->type,
            'credit_limit' => $partner->credit_limit,
            'partner_origin' => $partner->partnerOrigin?->name,
            'partner_classification' => $partner->partnerClassification?->name,
            'commercial_responsible' => $partner->commercialResponsible?->name,
            'contacts' => $partner->contacts,
            'addresses' => $partner->addresses,
            'bank_accounts' => $partner->bankAccounts,
            'custom_fields' => $partner->custom_fields,
        ];

        return $this->json(['profile' => $profile]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'partner_id' => $schema->string()->description('UUID do parceiro')->required(),
        ];
    }
}
