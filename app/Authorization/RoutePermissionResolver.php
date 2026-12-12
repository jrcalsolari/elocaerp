<?php

declare(strict_types=1);

namespace App\Authorization;

final class RoutePermissionResolver
{
    /**
     * @var array<string, string>|null
     */
    private static ?array $explicitMap = null;

    public static function permissionFor(?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }

        if (RoutePermissionHeuristics::isAllowlisted($routeName)) {
            return null;
        }

        self::$explicitMap ??= self::loadExplicitMap();

        if (isset(self::$explicitMap[$routeName])) {
            return self::$explicitMap[$routeName];
        }

        return RoutePermissionHeuristics::resolve($routeName);
    }

    /**
     * @return array<string, string>
     */
    private static function loadExplicitMap(): array
    {
        $path = __DIR__.'/generated/route_permissions.php';

        if (! is_file($path)) {
            return [];
        }

        $map = require $path;

        return is_array($map) ? $map : [];
    }
}
