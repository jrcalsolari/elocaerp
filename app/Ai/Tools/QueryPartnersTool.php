<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\Partner;
use App\Services\CustomField\CustomFieldService;
use App\Services\Partner\PartnerService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Status\StatusDefinitionJoin;
use App\Support\Tql\PartnerTqlFields;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryPartnersTool implements Approvable, Tool
{
    /**
     * Rankings por movimento comercial: métrica pedida → tipo de documento somado.
     *
     * @var array<string, CommercialDocumentType>
     */
    private const RANKINGS = [
        'purchases_total' => CommercialDocumentType::PurchaseOrder,
        'sales_total' => CommercialDocumentType::Sale,
        'rentals_total' => CommercialDocumentType::Rental,
    ];

    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerService $partnerService,
    ) {
        $this->withoutApproval();
    }

    public function description(): Stringable|string
    {
        return 'Consulta parceiros no banco e retorna total + registros para RESPONDER NO CHAT. '
            .'Use em perguntas como "quantos clientes inativos?", "clientes na cidade de Itatinga", "fornecedores em SP". '
            .'Para cidade use o parâmetro city (endereço principal) ou TQL endereco_city ~ "Nome". '
            .'Para UF use state ou endereco_state = "SP". '
            .'Para RANKING ("qual fornecedor tem mais compras?", "top 5 clientes em vendas", "quem mais locou este ano") '
            .'use order_by (purchases_total, sales_total ou rentals_total), opcionalmente com issue_date_from/issue_date_to: '
            .'soma TODOS os documentos do cadastro (exceto cancelados) e devolve os parceiros em ordem decrescente — nunca monte ranking chamando insights um a um. '
            .'NÃO altera a listagem da tela — para isso use ProposeListFilterTool só quando pedirem filtrar a lista.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $tql = trim((string) $request->string('tql'));
        $city = trim((string) $request->string('city'));
        $state = strtoupper(trim((string) $request->string('state')));
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);
        $orderBy = trim((string) $request->string('order_by'));
        $issueDateFrom = trim((string) $request->string('issue_date_from'));
        $issueDateTo = trim((string) $request->string('issue_date_to'));

        if ($orderBy !== '' && ! array_key_exists($orderBy, self::RANKINGS)) {
            return $this->json(['error' => 'order_by inválido. Use: '.implode(', ', array_keys(self::RANKINGS)).'.']);
        }

        if ($search === '' && $tql === '' && $city === '' && $state === '' && $orderBy === '' && $this->context->partnerRole === null) {
            return $this->json(['error' => 'Informe search, city, state, tql ou order_by para consultar.']);
        }

        $query = $this->context->partnerRole
            ? $this->partnerService->queryForRole($this->context->partnerRole)
            : $this->partnerService->queryAll();

        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search) ?? '';

            $query->where(function ($builder) use ($search, $digits) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('legal_name', 'like', "%{$search}%")
                    ->orWhere('trade_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('endereco', fn ($address) => $address->where('city', 'like', "%{$search}%"));

                if ($digits !== '') {
                    $builder->orWhere('document_digits', $digits);

                    if (strlen($digits) >= 4) {
                        $builder->orWhere('document_digits', 'like', "%{$digits}%");
                    }
                }
            });
        }

        if ($city !== '') {
            $needle = mb_strtolower($city);
            $query->whereHas('endereco', fn ($address) => $address->whereRaw('LOWER(city) LIKE ?', ["%{$needle}%"]));
        }

        if ($state !== '') {
            $query->whereHas('endereco', fn ($address) => $address->whereRaw('UPPER(state) = ?', [$state]));
        }

        $fields = app(CustomFieldService::class)->injectTqlFields('partner', PartnerTqlFields::definitions());
        $compilerFields = SimpleFieldQlSchema::compilerFields($fields);

        if ($tql !== '') {
            $validationError = app(SimpleFieldQlService::class)->validate($query, $tql, $compilerFields);

            if ($validationError !== null) {
                return $this->json(['error' => $validationError]);
            }

            app(SimpleFieldQlService::class)->applySafely($query, $tql, $compilerFields);
        }

        $columns = ['id', 'name', 'legal_name', 'trade_name', 'document', 'email', 'phone', 'status'];
        $query->select(array_map(fn (string $column) => $query->qualifyColumn($column), $columns));
        StatusDefinitionJoin::addLabelSelect($query, EntityType::Partner);

        if ($orderBy !== '') {
            $this->applyRanking($query, self::RANKINGS[$orderBy], $issueDateFrom, $issueDateTo);
        }

        $total = (clone $query)->count();

        $partners = $query->limit($limit)->get();

        return $this->json(array_filter([
            'total' => $total,
            'showing' => $partners->count(),
            'role' => $this->context->partnerRole?->value,
            'ranking' => $orderBy !== '' ? [
                'order_by' => $orderBy,
                'document_type' => self::RANKINGS[$orderBy]->value,
                'issue_date_from' => $issueDateFrom ?: null,
                'issue_date_to' => $issueDateTo ?: null,
                'note' => 'Soma de commercial_documents.total por parceiro, sem documentos cancelados. total = parceiros com movimento.',
            ] : null,
            'partners' => $partners->map(fn (Partner $partner) => array_filter([
                'id' => $partner->id,
                'name' => $partner->name,
                'legal_name' => $partner->legal_name,
                'document' => $partner->document,
                'email' => $partner->email,
                'phone' => $partner->phone,
                'status' => $partner->status,
                'status_label' => $partner->getAttribute('status_label'),
                'ranking_total' => $orderBy !== '' ? round((float) $partner->ranking_total, 2) : null,
                'ranking_count' => $orderBy !== '' ? (int) $partner->ranking_count : null,
            ], fn ($value) => $value !== null))->all(),
        ], fn ($value) => $value !== null));
    }

    /**
     * Restringe aos parceiros com documentos do tipo e ordena pela soma do total (decrescente).
     *
     * @param  Builder<Partner>  $query
     */
    private function applyRanking(Builder $query, CommercialDocumentType $type, string $issueDateFrom, string $issueDateTo): void
    {
        $documents = fn () => CommercialDocument::query()
            ->where('type', $type->value)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->when($issueDateFrom !== '', fn (Builder $builder) => $builder->whereDate('issue_date', '>=', $issueDateFrom))
            ->when($issueDateTo !== '', fn (Builder $builder) => $builder->whereDate('issue_date', '<=', $issueDateTo));

        $documentsOfPartner = fn () => $documents()->whereIn(
            'id',
            CommercialDocumentParty::query()
                ->select('commercial_document_id')
                ->whereColumn('commercial_document_parties.partner_id', $query->qualifyColumn('id')),
        );

        $query
            ->whereIn($query->qualifyColumn('id'), CommercialDocumentParty::query()
                ->select('partner_id')
                ->whereIn('commercial_document_id', $documents()->select('id')))
            ->addSelect([
                'ranking_total' => $documentsOfPartner()->selectRaw('COALESCE(SUM(total), 0)'),
                'ranking_count' => $documentsOfPartner()->selectRaw('COUNT(*)'),
            ])
            ->orderByDesc('ranking_total');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Busca textual por nome, documento, e-mail ou cidade'),
            'city' => $schema->string()->description('Cidade do endereço principal, ex: Itatinga'),
            'state' => $schema->string()->description('UF do endereço principal, ex: SP'),
            'tql' => $schema->string()->description('Filtro TQL. Endereço: endereco_city, endereco_state, endereco_zip_code. Ex: status = "active" AND endereco_city ~ "Itatinga"'),
            'limit' => $schema->integer()->description('Máximo de registros retornados (1–25, padrão 10)'),
            'order_by' => $schema->string()->enum(array_keys(self::RANKINGS))->description('Ranking decrescente pela soma do valor dos documentos: purchases_total (pedidos de compra), sales_total (vendas), rentals_total (locações). Ex.: "fornecedor com mais compras" → purchases_total, limit 1'),
            'issue_date_from' => $schema->string()->description('Ranking: data de emissão inicial (YYYY-MM-DD), opcional'),
            'issue_date_to' => $schema->string()->description('Ranking: data de emissão final (YYYY-MM-DD), opcional'),
        ];
    }
}
