<?php

namespace App\Console\Commands;

use App\Authorization\RoutePermissionHeuristics;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

class BuildRoutePermissionMapCommand extends Command
{
    protected $signature = 'permissions:build-route-map
                            {--check : Falha se route_permissions.php estiver desatualizado}';

    protected $description = 'Gera app/Authorization/generated/route_permissions.php a partir das rotas nomeadas';

    public function handle(): int
    {
        $map = self::buildMap();
        $contents = self::formatMapContents($map);
        $path = app_path('Authorization/generated/route_permissions.php');

        if ($this->option('check')) {
            if (! is_file($path) || file_get_contents($path) !== $contents) {
                $this->error('route_permissions.php desatualizado. Rode: php artisan permissions:build-route-map');

                return self::FAILURE;
            }

            $this->info('Mapa RBAC de rotas está atualizado ('.count($map).' rotas).');

            return self::SUCCESS;
        }

        $dir = app_path('Authorization/generated');

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($path, $contents);

        $this->info('Mapa gerado com '.count($map).' rotas.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    public static function buildMap(): array
    {
        $map = [];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name) || $name === '') {
                continue;
            }

            if (RoutePermissionHeuristics::isAllowlisted($name)) {
                continue;
            }

            $permission = RoutePermissionHeuristics::resolve($name);

            if ($permission !== null) {
                $map[$name] = $permission;
            }
        }

        ksort($map);

        return $map;
    }

    /**
     * @param  array<string, string>  $map
     */
    public static function formatMapContents(array $map): string
    {
        $lines = [
            '<?php',
            '',
            '// Gerado por permissions:build-route-map — não editar manualmente.',
            '',
            'return [',
        ];

        foreach ($map as $route => $permission) {
            $lines[] = '    '.var_export($route, true).' => '.var_export($permission, true).',';
        }

        $lines[] = '];';
        $lines[] = '';

        return implode("\n", $lines);
    }
}
