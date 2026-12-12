<?php

namespace App\Automation\Catalog;

use App\Automation\Catalog\Modules\CatalogAgentDefinitions;
use App\Support\Onboarding\CompanyModules;

final class DefaultAgentsCatalog
{
    /**
     * @return array<string, array{
     *     module: string,
     *     name: string,
     *     instructions: string,
     *     autonomy: string,
     *     observe_delivery?: array<string, mixed>|null,
     *     requires_modules: list<list<string>>,
     *     automation: array{name: string, trigger_config: array<string, mixed>, filter_config: ?array<string, mixed>, flow_graph: array<string, mixed>}
     * }>
     */
    public static function agents(): array
    {
        return CatalogAgentDefinitions::all();
    }

    public static function moduleKey(string $catalogKey): ?string
    {
        return self::agents()[$catalogKey]['module'] ?? null;
    }

    /**
     * O cargo de catálogo faz sentido para os módulos contratados pela empresa atual?
     * (empresa sem restrição de módulos = todos disponíveis)
     */
    public static function isAvailableForCompany(string $catalogKey): bool
    {
        foreach (CatalogAgentDefinitions::requiredModules($catalogKey) as $anyOf) {
            if (! CompanyModules::has($anyOf)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cargos de catálogo disponíveis para os módulos da empresa atual.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function agentsForCompany(): array
    {
        return array_filter(
            self::agents(),
            fn (string $catalogKey) => self::isAvailableForCompany($catalogKey),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Grupos (comercial, fiscal…) que têm ao menos um cargo disponível para a empresa.
     *
     * @return list<string>
     */
    public static function availableModuleKeys(): array
    {
        return array_values(array_unique(array_map(
            fn (array $definition) => $definition['module'],
            self::agentsForCompany(),
        )));
    }
}
