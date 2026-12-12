<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Authorization\RoutePermissionResolver;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\PartnerRoleKind;
use App\Http\Requests\Commercial\StorePriceTableRequest;
use App\Http\Requests\Settings\StorePdvScaleRequest;
use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\PdvScale;
use App\Models\PriceTable;
use App\Models\ProductCategory;
use App\Models\SalesChannel;
use App\Services\Commercial\PriceTableService;
use App\Services\Integrations\Inbound\Targets\EmployeePartnerTarget;
use App\Services\Integrations\Inbound\Targets\FinancialTitleTarget;
use App\Services\Integrations\Inbound\Targets\PartnerRoleTarget;
use App\Services\Integrations\Inbound\Targets\ProductTarget;
use App\Services\Integrations\Inbound\Targets\ServiceTarget;
use App\Support\Import\Entities\AllPartnersTarget;
use App\Support\Import\Entities\EntitySpecEntity;
use App\Support\Import\Entities\InboundTargetEntity;
use App\Support\Import\Entities\RulesEntity;
use App\Support\Validation\FormRequestIntrospector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Cadastros que aceitam importação, pela mesma chave do registro de exportação da listagem.
 *
 * Para colocar um cadastro novo na importação: se ele já tem spec no copiloto ({@see EntitySpecCatalog})
 * basta incluir a chave em SPEC_KEYS; senão, registre um adaptador aqui.
 */
final class ImportableEntityRegistry
{
    /**
     * Specs do copiloto que são cadastros importáveis (documentos, movimentos e configurações estruturais ficam de fora).
     */
    private const SPEC_KEYS = [
        'branches' => 'Filiais',
        'warehouses' => 'Depósitos',
        'cost-centers' => 'Centros de custo',
        'product-units' => 'Unidades de produto',
        'payment-methods' => 'Formas de pagamento',
        'financial-accounts' => 'Contas financeiras',
        'chart-of-accounts' => 'Plano de contas',
        'pdv-registers' => 'Caixas do PDV',
        'service-activities' => 'Atividades de serviço',
        'interstate-rates' => 'Alíquotas interestaduais',
        'operation-natures' => 'Naturezas de operação',
        'field-activity-types' => 'Tipos de atividade',
        'field-skills' => 'Habilidades',
        'field-teams' => 'Equipes',
        'field-territories' => 'Territórios',
    ];

    /**
     * Cadastros usados só como destino de relacionamento (criação automática por nome), sem botão próprio.
     */
    private const RELATION_ONLY = ['product-categories'];

    /** @var array<string, ImportableEntity>|null */
    private ?array $entities = null;

    public function __construct(
        private readonly EntitySpecCatalog $specs,
    ) {}

    /**
     * @return array<string, ImportableEntity>
     */
    public function all(): array
    {
        return $this->entities ??= $this->build();
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]) && ! in_array($key, self::RELATION_ONLY, true);
    }

    public function get(string $key): ImportableEntity
    {
        if (! $this->has($key)) {
            throw new InvalidArgumentException("Cadastro sem importação: {$key}");
        }

        return $this->all()[$key];
    }

    /**
     * Cadastro que recebe a criação automática de um relacionamento (FK) apontando para a tabela.
     * Para parceiros, o papel vem do nome da coluna (supplier_id cria fornecedor, carrier_id transportadora…).
     */
    public function forReference(string $table, string $column): ?ImportableEntity
    {
        $entities = $this->all();

        if ($table === 'partners') {
            $role = match (true) {
                Str::contains($column, ['supplier', 'fornecedor']) => PartnerRoleKind::Supplier,
                Str::contains($column, ['carrier', 'transportadora', 'shipper']) => PartnerRoleKind::Carrier,
                Str::contains($column, ['representative', 'seller', 'salesperson', 'vendedor']) => PartnerRoleKind::Representative,
                Str::contains($column, ['employee', 'technician', 'funcionario']) => PartnerRoleKind::Employee,
                Str::contains($column, ['lead']) => PartnerRoleKind::Lead,
                default => PartnerRoleKind::Client,
            };

            return $entities['partners.'.$role->value] ?? null;
        }

        if ($table === 'products') {
            return $entities['products'] ?? null;
        }

        foreach ($entities as $entity) {
            if ($entity->table() === $table) {
                return $entity;
            }
        }

        return null;
    }

    /**
     * @return array<string, ImportableEntity>
     */
    private function build(): array
    {
        $entities = [];

        foreach ($this->partnerEntities() as $entity) {
            $entities[$entity->key()] = $entity;
        }

        $entities['products'] = new InboundTargetEntity(
            target: new ProductTarget,
            key: 'products',
            label: 'Produtos',
            singular: 'produto',
            updatePermission: 'products.update',
            scope: fn (Builder $query) => $query->where('is_service', false),
            statusEntity: EntityType::Product,
            customFieldEntity: EntityType::Product->value,
        );

        $entities['services'] = new InboundTargetEntity(
            target: new ServiceTarget,
            key: 'services',
            label: 'Serviços',
            singular: 'serviço',
            updatePermission: 'services.update',
            scope: fn (Builder $query) => $query->where('is_service', true),
            statusEntity: EntityType::Product,
            customFieldEntity: EntityType::Product->value,
        );

        foreach (FinancialTitleType::cases() as $type) {
            $key = 'financial-titles.'.$type->value;
            $entities[$key] = new InboundTargetEntity(
                target: new FinancialTitleTarget($type),
                key: $key,
                label: $type === FinancialTitleType::Receivable ? 'Contas a receber' : 'Contas a pagar',
                singular: $type === FinancialTitleType::Receivable ? 'conta a receber' : 'conta a pagar',
                updatePermission: 'financial.titles.update',
                scope: fn (Builder $query) => $query->where('type', $type->value),
                statusEntity: EntityType::FinancialTitle,
                customFieldEntity: EntityType::FinancialTitle->value,
                displayColumn: 'description',
            );
        }

        foreach (self::SPEC_KEYS as $key => $title) {
            if ($this->specs->has($key) && $this->specs->get($key)->canCreate()) {
                $entities[$key] = new EntitySpecEntity($this->specs->get($key), $title);
            }
        }

        foreach ($this->lookupEntities() as $entity) {
            $entities[$entity->key()] = $entity;
        }

        $entities['price-tables'] = new RulesEntity(
            key: 'price-tables',
            label: 'Tabelas de preço',
            singular: 'tabela de preço',
            model: PriceTable::class,
            createPermission: $this->permission('commercial.price-tables.store'),
            updatePermission: $this->permission('commercial.price-tables.update'),
            rules: fn (?Model $existing) => FormRequestIntrospector::rules(StorePriceTableRequest::class, 'commercial.price-tables.store'),
            attributes: FormRequestIntrospector::attributes(StorePriceTableRequest::class),
            creator: fn (array $data) => app(PriceTableService::class)->create($data),
            updater: fn (Model $record, array $data) => app(PriceTableService::class)->update($record, $data),
        );

        $entities['pdv-scales'] = new RulesEntity(
            key: 'pdv-scales',
            label: 'Balanças do PDV',
            singular: 'balança',
            model: PdvScale::class,
            createPermission: $this->permission('settings.pdv-scales.store'),
            updatePermission: $this->permission('settings.pdv-scales.update'),
            rules: fn (?Model $existing) => FormRequestIntrospector::rules(StorePdvScaleRequest::class, 'settings.pdv-scales.store'),
            attributes: FormRequestIntrospector::attributes(StorePdvScaleRequest::class),
            creator: fn (array $data) => PdvScale::query()->create([...$data, 'protocol' => $data['protocol'] ?? 'stub']),
        );

        $entities['product-categories'] = new RulesEntity(
            key: 'product-categories',
            label: 'Categorias de produto',
            singular: 'categoria',
            model: ProductCategory::class,
            createPermission: $this->permission('settings.product-categories.store'),
            updatePermission: $this->permission('settings.product-categories.update'),
            rules: fn (?Model $existing) => [
                'name' => ['required', 'string', 'max:255'],
                'parent_id' => ['nullable', 'exists:product_categories,id'],
                'active' => ['boolean'],
            ],
            attributes: ['name' => 'nome', 'parent_id' => 'categoria pai'],
            creator: fn (array $data) => ProductCategory::query()->create([
                ...$data,
                'slug' => Str::slug((string) $data['name']),
                'active' => $data['active'] ?? true,
            ]),
        );

        return $entities;
    }

    /**
     * @return list<ImportableEntity>
     */
    private function partnerEntities(): array
    {
        $scope = fn (Builder $query) => $query->whereNull('merged_into_id');
        $customFields = EntityType::Partner->value;

        $entities = [new InboundTargetEntity(
            target: new AllPartnersTarget,
            key: 'partners',
            label: 'Parceiros',
            singular: 'parceiro',
            updatePermission: 'partners.update',
            scope: $scope,
            statusEntity: EntityType::Partner,
            customFieldEntity: $customFields,
        )];

        foreach (PartnerRoleKind::cases() as $role) {
            $entities[] = new InboundTargetEntity(
                target: $role === PartnerRoleKind::Employee ? new EmployeePartnerTarget : new PartnerRoleTarget($role),
                key: 'partners.'.$role->value,
                label: $role->label(),
                singular: Str::lower($role->labelSingular()),
                updatePermission: $role->permission('update'),
                scope: $scope,
                statusEntity: EntityType::Partner,
                customFieldEntity: $customFields,
            );
        }

        return $entities;
    }

    /**
     * Lookups validados inline nos controllers de Settings: mesmas regras (nome único por tabela).
     *
     * @return list<ImportableEntity>
     */
    private function lookupEntities(): array
    {
        $lookups = [
            ['sales-channels', 'Canais de venda', 'canal de venda', SalesChannel::class],
            ['contact-types', 'Tipos de contato', 'tipo de contato', ContactType::class],
            ['address-types', 'Tipos de endereço', 'tipo de endereço', AddressType::class],
            ['partner-origins', 'Origens de parceiro', 'origem', PartnerOrigin::class],
            ['partner-classifications', 'Classificações de parceiro', 'classificação', PartnerClassification::class],
        ];

        $entities = [];

        foreach ($lookups as [$key, $label, $singular, $model]) {
            $table = (new $model)->getTable();
            $isAddressType = $model === AddressType::class;

            $entities[] = new RulesEntity(
                key: $key,
                label: $label,
                singular: $singular,
                model: $model,
                createPermission: $this->permission("settings.{$key}.store"),
                updatePermission: $this->permission("settings.{$key}.update"),
                rules: fn (?Model $existing) => array_filter([
                    'name' => [
                        $existing === null ? 'required' : 'sometimes',
                        'string',
                        'max:255',
                        Rule::unique($table, 'name')->ignore($existing?->getKey()),
                    ],
                    'active' => ['boolean'],
                    'is_primary' => $isAddressType ? ['boolean'] : null,
                ]),
                attributes: ['name' => 'nome', 'active' => 'ativo', 'is_primary' => 'tipo principal'],
                creator: $isAddressType
                    ? fn (array $data) => DB::transaction(function () use ($data) {
                        if (! empty($data['is_primary'])) {
                            AddressType::clearOtherPrimaries();
                        }

                        return AddressType::query()->create($data);
                    })
                    : null,
            );
        }

        return $entities;
    }

    private function permission(string $routeName): ?string
    {
        return RoutePermissionResolver::permissionFor($routeName);
    }
}
