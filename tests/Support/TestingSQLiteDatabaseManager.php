<?php

namespace Tests\Support;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;

/**
 * Tenant SQLite em /tmp durante testes — evita database/tenantdemo root-owned.
 */
class TestingSQLiteDatabaseManager extends SQLiteDatabaseManager
{
    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        try {
            $path = $this->pathFromName($tenant->database()->getName());
            $written = file_put_contents($path, '') !== false;

            if ($written) {
                @chmod($path, 0666);
            }

            return $written;
        } catch (\Throwable) {
            return false;
        }
    }

    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        try {
            $path = $this->pathFromName($tenant->database()->getName());

            if (file_exists($path)) {
                unlink($path);
            }

            foreach ([$path.'-wal', $path.'-shm', $path.'-journal'] as $sidecar) {
                if (file_exists($sidecar)) {
                    @unlink($sidecar);
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function databaseExists(string $name): bool
    {
        return file_exists($this->pathFromName($name));
    }

    public function makeConnectionConfig(array $baseConfig, string $databaseName): array
    {
        $baseConfig['database'] = $this->pathFromName($databaseName);

        return $baseConfig;
    }

    private static ?bool $usesTempDirectory = null;

    public static function pathFromName(string $name): string
    {
        $prefix = env('TESTING_SQLITE_PREFIX', 'gestaohub');
        $token = getenv('TEST_TOKEN') ?: ($_SERVER['TEST_TOKEN'] ?? '');

        if (is_string($token) && $token !== '') {
            $prefix .= '-w'.$token;
        } else {
            $prefix .= '-p'.getmypid();
        }

        // Decidido uma vez por processo: um teste que troca o ambiente (ex.: production) continua no mesmo arquivo.
        $useTmp = self::$usesTempDirectory ??= (! function_exists('app')
            || ! app()->bound('config')
            || app()->environment('testing'));

        $dir = $useTmp
            ? sys_get_temp_dir()
            : storage_path('framework/testing/sqlite');

        if (! $useTmp) {
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }

            @chmod($dir, 0777);
        }

        return $dir.'/'.$prefix.'-'.$name.'.sqlite';
    }
}
