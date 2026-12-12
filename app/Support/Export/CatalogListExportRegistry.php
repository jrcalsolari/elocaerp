<?php

namespace App\Support\Export;

use App\Ai\Support\AiAssistantContext;
use App\Enums\PartnerRoleKind;
use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\CostCenter;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\ProductUnit;
use App\Models\SalesChannel;
use App\Services\Tql\SimpleFieldQlService;
use InvalidArgumentException;

class CatalogListExportRegistry
{
    /**
     * @var array<string, array{handler: CatalogListExportHandler, export_route: string}>
     */
    private array $entries = [];

    public function __construct(
        private readonly SimpleFieldQlService $tql,
    ) {
        $this->registerLookups();
        $this->registerPartners();
        $this->register(
            'products',
            new ProductCatalogExportHandler($this->tql),
            'products.export',
        );
        $this->register(
            'services',
            new ServiceCatalogExportHandler($this->tql),
            'services.export',
        );

        CatalogCadastroExportRegistrar::register($this, $this->tql);
        ModuleListExportRegistrar::register($this, $this->tql);
    }

    public function get(string $key): CatalogListExportHandler
    {
        if (! isset($this->entries[$key])) {
            throw new InvalidArgumentException("Exportação de catálogo desconhecida: {$key}");
        }

        return $this->entries[$key]['handler'];
    }

    public function exportRoute(string $key): string
    {
        if (! isset($this->entries[$key])) {
            throw new InvalidArgumentException("Exportação de catálogo desconhecida: {$key}");
        }

        return $this->entries[$key]['export_route'];
    }

    /**
     * @return array{key: string, handler: CatalogListExportHandler, export_route: string}|null
     */
    public function resolveFromContext(AiAssistantContext $context): ?array
    {
        if ($context->isLookupContext()) {
            $key = (string) $context->lookupAgentKey();

            return $this->has($key) ? $this->entry($key) : null;
        }

        $screenKey = $context->screenAgentKey();

        if ($this->has($screenKey)) {
            return $this->entry($screenKey);
        }

        if ($context->partnerRole !== null) {
            $roleKey = 'partners.'.$context->partnerRole->value;

            if ($this->has($roleKey)) {
                return $this->entry($roleKey);
            }
        }

        if ($context->route === 'partners.index' && $this->has('partners')) {
            return $this->entry('partners');
        }

        return null;
    }

    public function has(string $key): bool
    {
        return isset($this->entries[$key]);
    }

    public function register(string $key, CatalogListExportHandler $handler, string $exportRoute): void
    {
        $this->entries[$key] = [
            'handler' => $handler,
            'export_route' => $exportRoute,
        ];
    }

    /**
     * @return array{key: string, handler: CatalogListExportHandler, export_route: string}
     */
    private function entry(string $key): array
    {
        return [
            'key' => $key,
            'handler' => $this->get($key),
            'export_route' => $this->exportRoute($key),
        ];
    }

    private function registerLookups(): void
    {
        $lookups = [
            ['sales-channels', 'Canais de venda', 'canais-de-venda', 'commercial.documents.view', SalesChannel::class, [['key' => 'name', 'label' => 'Nome']], ['name'], 'settings.sales-channels.export'],
            ['contact-types', 'Tipos de contato', 'tipos-de-contato', 'partners.view', ContactType::class, [['key' => 'name', 'label' => 'Nome']], ['name'], 'settings.contact-types.export'],
            ['address-types', 'Tipos de endereço', 'tipos-de-endereco', 'partners.view', AddressType::class, [
                ['key' => 'name', 'label' => 'Nome'],
                ['key' => 'is_primary', 'label' => 'Tipo principal', 'type' => 'boolean'],
            ], ['name'], 'settings.address-types.export'],
            ['partner-origins', 'Origens de parceiro', 'origens-de-parceiro', 'partners.view', PartnerOrigin::class, [['key' => 'name', 'label' => 'Nome']], ['name'], 'settings.partner-origins.export'],
            ['partner-classifications', 'Classificações de parceiro', 'classificacoes-de-parceiro', 'partners.view', PartnerClassification::class, [['key' => 'name', 'label' => 'Nome']], ['name'], 'settings.partner-classifications.export'],
            ['product-units', 'Unidades de produto', 'unidades-de-produto', 'products.view', ProductUnit::class, [
                ['key' => 'code', 'label' => 'Código'],
                ['key' => 'name', 'label' => 'Nome'],
            ], ['code', 'name'], 'settings.product-units.export'],
            ['cost-centers', 'Centros de custo', 'centros-de-custo', 'financial.titles.view', CostCenter::class, [
                ['key' => 'code', 'label' => 'Código'],
                ['key' => 'name', 'label' => 'Nome'],
            ], ['code', 'name'], 'settings.cost-centers.export'],
        ];

        foreach ($lookups as [$key, $title, $filename, $permission, $model, $fields, $search, $route]) {
            $this->register(
                $key,
                new LookupCatalogExportHandler(
                    key: $key,
                    title: $title,
                    filenamePrefix: $filename,
                    permission: $permission,
                    modelClass: $model,
                    fields: $fields,
                    searchColumns: $search,
                    tql: $this->tql,
                ),
                $route,
            );
        }
    }

    private function registerPartners(): void
    {
        $this->register(
            'partners',
            new AllPartnersCatalogExportHandler($this->tql),
            'partners.export',
        );

        foreach (PartnerRoleKind::cases() as $role) {
            $this->register(
                'partners.'.$role->value,
                new PartnerCatalogExportHandler($role, $this->tql),
                $role->exportRoute(),
            );
        }
    }
}
