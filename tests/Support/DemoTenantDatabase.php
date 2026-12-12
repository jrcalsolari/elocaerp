<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Stancl\Tenancy\Database\DatabaseManager as TenancyDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;

class DemoTenantDatabase
{
    public static function templateConnection(): string
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return 'sqlite';
        }

        return config('tenancy.database.template_tenant_connection')
            ?? config('tenancy.database.central_connection', config('database.default'));
    }

    public static function usesMysql(): bool
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return false;
        }

        return config('database.connections.'.self::templateConnection().'.driver') === 'mysql';
    }

    public static function databaseName(): string
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return 'tenantdemo';
        }

        return config('tenancy.database.prefix', 'tenant').'demo';
    }

    public static function dropIfExists(): void
    {
        $databaseName = self::databaseName();

        if (self::usesMysql()) {
            DB::connection(self::templateConnection())->statement(
                'DROP DATABASE IF EXISTS `'.$databaseName.'`'
            );

            return;
        }

        self::purgeSqliteFiles();
    }

    public static function purge(): void
    {
        if (! app()->bound('db')) {
            self::purgeSqliteFiles();

            return;
        }

        if (function_exists('tenancy') && app()->bound('tenancy') && tenancy()->initialized) {
            tenancy()->end();
        }

        if (app()->bound(TenancyDatabaseManager::class)) {
            app(TenancyDatabaseManager::class)->reconnectToCentral();
        }

        DB::disconnect('tenant');
        DB::purge('tenant');

        $databaseName = self::databaseName();

        if (self::usesMysql()) {
            if (! app()->environment('testing')) {
                return;
            }

            DB::connection(self::templateConnection())->statement(
                'DROP DATABASE IF EXISTS `'.$databaseName.'`'
            );

            return;
        }

        self::purgeSqliteFiles();
    }

    protected static function purgeSqliteFiles(): void
    {
        $base = self::tenantDbPath();

        foreach ([$base, $base.'-wal', $base.'-shm', $base.'-journal', self::snapshotPath()] as $path) {
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        clearstatcache();
    }

    public static function snapshotPath(): string
    {
        return self::tenantDbPath().'.seed';
    }

    public static function hasSeedSnapshot(): bool
    {
        $path = self::snapshotPath();

        return is_file($path) && filesize($path) > 0;
    }

    public static function captureSeedSnapshot(): void
    {
        if (function_exists('tenancy') && app()->bound('tenancy') && tenancy()->initialized) {
            try {
                DB::connection('tenant')->statement('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (\Throwable) {
                // O arquivo principal segue utilizável quando o journal não está ativo.
            }

            tenancy()->end();
        }

        DB::disconnect('tenant');
        DB::purge('tenant');

        $source = self::tenantDbPath();
        if (! is_file($source) || filesize($source) === 0) {
            return;
        }

        File::copy($source, self::snapshotPath());
        @chmod(self::snapshotPath(), 0666);
    }

    public static function restoreSeedSnapshot(): void
    {
        if (! self::hasSeedSnapshot()) {
            return;
        }

        if (function_exists('tenancy') && app()->bound('tenancy') && tenancy()->initialized) {
            tenancy()->end();
        }

        DB::disconnect('tenant');
        DB::purge('tenant');

        $target = self::tenantDbPath();
        File::copy(self::snapshotPath(), $target);
        self::ensureSqliteWritable(self::databaseName());

        foreach ([$target.'-wal', $target.'-shm', $target.'-journal'] as $sidecar) {
            if (File::exists($sidecar)) {
                File::delete($sidecar);
            }
        }

        clearstatcache();
    }

    public static function tenantDbPath(): string
    {
        $name = self::databaseName();

        if (function_exists('app') && app()->bound('config') && app()->environment('testing')) {
            return TestingSQLiteDatabaseManager::pathFromName($name);
        }

        return database_path($name);
    }

    protected static function sqliteManager(): SQLiteDatabaseManager
    {
        if (function_exists('app') && app()->bound('config') && app()->environment('testing')) {
            return new TestingSQLiteDatabaseManager;
        }

        return new SQLiteDatabaseManager;
    }

    public static function ensureSqliteWritable(string $databaseName): void
    {
        $base = app()->environment('testing')
            ? TestingSQLiteDatabaseManager::pathFromName($databaseName)
            : database_path($databaseName);

        foreach ([$base, $base.'-wal', $base.'-shm', $base.'-journal'] as $path) {
            if (File::exists($path)) {
                @chmod($path, 0666);
            }
        }
    }

    public static function purgeTenantRecord(): void
    {
        self::purge();

        if (! app()->bound('db')) {
            return;
        }

        Tenant::withoutEvents(function (): void {
            Tenant::query()->where('id', 'demo')->delete();
        });
    }

    public static function ensureDemoTenant(): Tenant
    {
        $tenant = Tenant::query()->find('demo');

        if ($tenant !== null && self::isMigrated()) {
            self::ensurePendingMigrations($tenant);

            return $tenant;
        }

        if ($tenant !== null) {
            return self::recreateDemoTenant();
        }

        if (self::exists() && self::isMigrated()) {
            $tenant = Tenant::withoutEvents(fn () => Tenant::query()->create(['id' => 'demo']));
            self::ensurePendingMigrations($tenant);

            return $tenant;
        }

        return self::recreateDemoTenant();
    }

    public static function ensurePendingMigrations(Tenant $tenant): void
    {
        if (! self::needsPendingMigrations()) {
            return;
        }

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        tenancy()->initialize($tenant);

        try {
            Artisan::call('tenants:migrate', [
                '--tenants' => [$tenant->id],
                '--force' => true,
            ]);
        } finally {
            tenancy()->end();
        }
    }

    public static function needsPendingMigrations(): bool
    {
        return self::needsAiContextMigration()
            || self::needsDocumentDigitsMigration()
            || self::needsUniquenessMigrations()
            || self::needsAutomationCenterMigration();
    }

    public static function needsAutomationCenterMigration(): bool
    {
        if (! self::exists()) {
            return false;
        }

        return ! self::tableExists('agent_automations');
    }

    private static function tableExists(string $table): bool
    {
        if (! self::usesMysql()) {
            $path = self::tenantDbPath();

            if (! is_file($path)) {
                return false;
            }

            $database = config('database.connections.'.self::templateConnection());
            $database['database'] = $path;
            config(['database.connections.tenant_migration_check' => $database]);

            try {
                $result = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1",
                    [$table]
                );

                return $result !== null;
            } finally {
                DB::purge('tenant_migration_check');
            }
        }

        $databaseName = self::databaseName();

        $result = DB::connection(self::templateConnection())->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.tables WHERE table_schema = ? AND table_name = ?',
            [$databaseName, $table]
        );

        return (int) ($result->aggregate ?? 0) > 0;
    }

    public static function needsUniquenessMigrations(): bool
    {
        if (! self::exists()) {
            return false;
        }

        return ! self::columnExists('products', 'sku_key')
            || ! self::indexExists('warehouses', 'warehouses_code_unique');
    }

    private static function columnExists(string $table, string $column): bool
    {
        if (! self::usesMysql()) {
            $path = self::tenantDbPath();

            if (! is_file($path)) {
                return false;
            }

            $database = config('database.connections.'.self::templateConnection());
            $database['database'] = $path;
            config(['database.connections.tenant_migration_check' => $database]);

            try {
                $result = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM pragma_table_info('{$table}') WHERE name = ? LIMIT 1",
                    [$column]
                );

                return $result !== null;
            } finally {
                DB::purge('tenant_migration_check');
            }
        }

        $databaseName = self::databaseName();

        $result = DB::connection(self::templateConnection())->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?',
            [$databaseName, $table, $column]
        );

        return (int) ($result->aggregate ?? 0) > 0;
    }

    private static function indexExists(string $table, string $indexName): bool
    {
        if (! self::usesMysql()) {
            $path = self::tenantDbPath();

            if (! is_file($path)) {
                return false;
            }

            $database = config('database.connections.'.self::templateConnection());
            $database['database'] = $path;
            config(['database.connections.tenant_migration_check' => $database]);

            try {
                $result = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND name = ? LIMIT 1",
                    [$table, $indexName]
                );

                return $result !== null;
            } finally {
                DB::purge('tenant_migration_check');
            }
        }

        $databaseName = self::databaseName();

        $result = DB::connection(self::templateConnection())->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [$databaseName, $table, $indexName]
        );

        return (int) ($result->aggregate ?? 0) > 0;
    }

    public static function needsDocumentDigitsMigration(): bool
    {
        if (! self::exists()) {
            return false;
        }

        if (! self::usesMysql()) {
            $path = self::tenantDbPath();

            if (! is_file($path)) {
                return false;
            }

            $database = config('database.connections.'.self::templateConnection());
            $database['database'] = $path;
            config(['database.connections.tenant_migration_check' => $database]);

            try {
                $column = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM pragma_table_info('partners') WHERE name = 'document_digits' LIMIT 1"
                );

                return $column === null;
            } finally {
                DB::purge('tenant_migration_check');
            }
        }

        $databaseName = self::databaseName();

        $result = DB::connection(self::templateConnection())->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?',
            [$databaseName, 'partners', 'document_digits']
        );

        return (int) ($result->aggregate ?? 0) === 0;
    }

    public static function needsAiContextMigration(): bool
    {
        if (! self::exists()) {
            return false;
        }

        if (! self::usesMysql()) {
            $path = self::tenantDbPath();

            if (! is_file($path)) {
                return false;
            }

            $database = config('database.connections.'.self::templateConnection());
            $database['database'] = $path;
            config(['database.connections.tenant_migration_check' => $database]);

            try {
                $table = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'ai_conversations' LIMIT 1"
                );

                if ($table === null) {
                    return false;
                }

                $contextColumn = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM pragma_table_info('ai_conversations') WHERE name = 'context_key' LIMIT 1"
                );

                return $contextColumn === null;
            } finally {
                DB::purge('tenant_migration_check');
            }
        }

        $databaseName = self::databaseName();

        $result = DB::connection(self::templateConnection())->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?',
            [$databaseName, 'ai_conversations', 'context_key']
        );

        return (int) ($result->aggregate ?? 0) === 0;
    }

    public static function isMigrated(): bool
    {
        if (! self::exists()) {
            return false;
        }

        if (! self::usesMysql()) {
            $path = self::tenantDbPath();

            if (! is_file($path) || filesize($path) === 0) {
                return false;
            }

            $databaseName = self::databaseName();
            $database = config('database.connections.'.self::templateConnection());
            $database['database'] = $path;

            config(['database.connections.tenant_migration_check' => $database]);

            try {
                $result = DB::connection('tenant_migration_check')->selectOne(
                    "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'fiscal_lc116_services' LIMIT 1"
                );
            } finally {
                DB::purge('tenant_migration_check');
            }

            return $result !== null;
        }

        $databaseName = self::databaseName();

        $result = DB::connection(self::templateConnection())->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.tables WHERE table_schema = ? AND table_name = ?',
            [$databaseName, 'partners']
        );

        return (int) ($result->aggregate ?? 0) > 0;
    }

    public static function recreateDemoTenant(): Tenant
    {
        self::purgeTenantRecord();
        self::purge();

        $tenant = Tenant::create(['id' => 'demo']);

        self::ensureSqliteWritable(self::databaseName());

        return $tenant;
    }

    public static function exists(): bool
    {
        $databaseName = self::databaseName();

        if (self::usesMysql()) {
            $manager = new MySQLDatabaseManager;
            $manager->setConnection(self::templateConnection());

            return $manager->databaseExists($databaseName);
        }

        return self::sqliteManager()->databaseExists($databaseName);
    }
}
