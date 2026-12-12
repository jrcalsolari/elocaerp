<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * O CI não gera public/build (o npm run build roda depois do Pest) e a suíte
 * Unit consulta o SQLite antes do RefreshDatabase da suíte Feature.
 */
final class TestingPrerequisites
{
    private static bool $schemaReady = false;

    public static function prepareFilesystem(): void
    {
        self::ensureSqliteFile();
        self::ensureViteManifest();
    }

    public static function ensureSchema(): void
    {
        if (self::$schemaReady || ! app()->environment('testing')) {
            return;
        }

        self::$schemaReady = true;

        if (config('database.default') !== 'sqlite') {
            return;
        }

        self::ensureSqliteFile();

        if (! Schema::hasTable('tenants')) {
            Artisan::call('migrate', ['--force' => true]);
        }

        if (! Schema::hasTable('tenants')) {
            return;
        }

        if (! DemoTenantDatabase::exists() || ! DemoTenantDatabase::isMigrated()) {
            Artisan::call('db:seed', ['--force' => true]);
        }
    }

    public static function ensureSqliteFile(): void
    {
        $path = dirname(__DIR__, 2).'/database/testing.sqlite';

        if (is_file($path)) {
            return;
        }

        touch($path);
        @chmod($path, 0666);
    }

    public static function ensureViteManifest(): void
    {
        $directory = dirname(__DIR__, 2).'/public/build';
        $path = $directory.'/manifest.json';

        if (is_file($path)) {
            return;
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents($path, json_encode([
            'resources/js/app.jsx' => [
                'file' => 'assets/app.js',
                'name' => 'app',
                'src' => 'resources/js/app.jsx',
                'isEntry' => true,
            ],
            'resources/js/site/main.js' => [
                'file' => 'assets/site.js',
                'name' => 'site',
                'src' => 'resources/js/site/main.js',
                'isEntry' => true,
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
}
