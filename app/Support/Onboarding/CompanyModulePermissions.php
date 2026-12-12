<?php

namespace App\Support\Onboarding;

use App\Authorization\PermissionCatalog;

/**
 * Filtro de exibição de permissões e eventos de notificação pelos módulos contratados da empresa.
 * A permissão é considerada do módulo das rotas que a exigem (mapa gerado `route_permissions.php`):
 * fica visível se ao menos uma dessas rotas estiver liberada; permissão sem rota = sempre visível.
 *
 * Só afeta o que é mostrado (tela de perfis, notificações) — Gates continuam definidos para todo o catálogo.
 */
final class CompanyModulePermissions
{
    /** @var array<string, list<string>>|null permissão → rotas */
    private static ?array $routesByPermission = null;

    public static function permissionVisible(string $permission): bool
    {
        $enabled = CompanyModules::enabled();

        if ($enabled === null) {
            return true;
        }

        $routes = self::routesByPermission()[$permission] ?? self::siblingRoutes($permission);

        if ($routes === []) {
            return true;
        }

        foreach ($routes as $routeName) {
            if (CompanyModuleCatalog::isRouteAllowed($routeName, $enabled)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Módulos/recursos do catálogo de permissões sem os recursos de módulos não contratados.
     *
     * @return list<array<string, mixed>>
     */
    public static function visiblePermissionModules(): array
    {
        $modules = [];

        foreach (PermissionCatalog::modules() as $module) {
            $resources = array_values(array_filter(
                $module['resources'] ?? [],
                fn (array $resource) => self::resourceVisible($resource),
            ));

            if ($resources !== []) {
                $modules[] = [...$module, 'resources' => $resources];
            }
        }

        return $modules;
    }

    /**
     * @param  array<string, array<string, mixed>>  $events  chave => evento (com `view_permission`)
     * @return array<string, array<string, mixed>>
     */
    public static function visibleNotificationEvents(array $events): array
    {
        return array_filter(
            $events,
            fn (array $event) => ! isset($event['view_permission'])
                || self::permissionVisible((string) $event['view_permission']),
        );
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private static function resourceVisible(array $resource): bool
    {
        $prefix = (string) ($resource['permissionPrefix'] ?? '');

        foreach ($resource['actions'] ?? [] as $action) {
            if (self::permissionVisible($prefix.'.'.$action['key'])) {
                return true;
            }
        }

        return ($resource['actions'] ?? []) === [];
    }

    /**
     * @return array<string, list<string>>
     */
    private static function routesByPermission(): array
    {
        if (self::$routesByPermission !== null) {
            return self::$routesByPermission;
        }

        $path = app_path('Authorization/generated/route_permissions.php');
        $map = is_file($path) ? require $path : [];
        $byPermission = [];

        foreach (is_array($map) ? $map : [] as $routeName => $permission) {
            // API REST espelha as telas e não tem regra de módulo própria: considerar só rotas web.
            if (str_starts_with((string) $routeName, 'api.')) {
                continue;
            }

            $byPermission[(string) $permission][] = (string) $routeName;
        }

        return self::$routesByPermission = $byPermission;
    }

    /**
     * Ação sem rota própria (ex.: imprimir, aprovar) herda as rotas das demais ações do mesmo recurso.
     *
     * @return list<string>
     */
    private static function siblingRoutes(string $permission): array
    {
        $separator = strrpos($permission, '.');

        if ($separator === false) {
            return [];
        }

        $prefix = substr($permission, 0, $separator + 1);
        $routes = [];

        foreach (self::routesByPermission() as $candidate => $candidateRoutes) {
            if (str_starts_with($candidate, $prefix) && ! str_contains(substr($candidate, strlen($prefix)), '.')) {
                $routes = [...$routes, ...$candidateRoutes];
            }
        }

        return $routes;
    }
}
