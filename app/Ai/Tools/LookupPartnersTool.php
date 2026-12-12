<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Enums\EntityType;
use App\Models\Partner;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupPartnersTool implements Approvable, Tool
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
        $roleHint = $this->context->partnerRole
            ? " Contexto da tela limita ao papel {$this->context->partnerRole->labelSingular()}."
            : '';

        return 'Busca parceiros por nome, razão social, nome fantasia, documento (CPF/CNPJ com ou sem máscara) ou e-mail. '
            .'Retorno: { count, partners[] com id (UUID), name, legal_name, document, email, phone, status }. Até 10 resultados. '
            .'Usado para resolver partner_id antes de UpdatePartnerTool, DeletePartnerTool ou GetPartnerInsightsTool, '
            .'e para verificar se documento já está cadastrado antes de CreatePartnerTool.'
            .$roleHint;
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $digits = preg_replace('/\D/', '', $search) ?? '';

        $query = Partner::query()->whereNull('merged_into_id');

        if ($this->context->partnerRole) {
            $query->where($this->context->partnerRole->flagColumn(), true);
        }

        $partners = $query
            ->where(function ($builder) use ($search, $digits) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('legal_name', 'like', "%{$search}%")
                    ->orWhere('trade_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");

                if ($digits !== '') {
                    $builder->orWhere('document_digits', $digits);

                    if (strlen($digits) >= 4) {
                        $builder->orWhere('document_digits', 'like', "%{$digits}%");
                    }

                    $formattedDocument = BrazilianInputNormalizer::formatDocument(
                        $digits,
                        match (strlen($digits)) {
                            14 => 'pj',
                            11 => 'pf',
                            default => null,
                        },
                    );

                    if ($formattedDocument) {
                        $builder->orWhere('document', $formattedDocument);
                    }
                }
            })
            ->limit(10)
            ->select(array_map(fn (string $column) => "partners.{$column}", ['id', 'name', 'legal_name', 'trade_name', 'document', 'email', 'phone', 'status']))
            ->tap(fn ($query) => StatusDefinitionJoin::addLabelSelect($query, EntityType::Partner))
            ->get();

        return $this->json([
            'count' => $partners->count(),
            'partners' => $partners->map(fn (Partner $partner) => [
                'id' => $partner->id,
                'name' => $partner->name,
                'legal_name' => $partner->legal_name,
                'document' => $partner->document,
                'email' => $partner->email,
                'phone' => $partner->phone,
                'status' => $partner->status,
                'status_label' => $partner->getAttribute('status_label'),
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description(CockpitToolDocs::PARTNER_SEARCH)->required(),
        ];
    }
}
