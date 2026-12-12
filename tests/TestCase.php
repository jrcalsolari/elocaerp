<?php

namespace Tests;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use League\OAuth2\Server\ResourceServer;
use Tests\Support\DemoTenantDatabase;
use Tests\Support\TestingSQLiteDatabaseManager;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * O DatabaseSeeder roda uma vez, no migrate:fresh, antes da transação.
     * Cada teste seguinte reaproveita esse estado em vez de recriar o tenant.
     *
     * @var bool
     */
    protected $seed = true;

    /**
     * @var list<string>
     */
    protected array $connectionsToTransact = ['sqlite'];

    public function createApplication()
    {
        $app = parent::createApplication();

        if ($app->environment('testing')) {
            $app['config']->set(
                'tenancy.database.managers.sqlite',
                TestingSQLiteDatabaseManager::class
            );

            $suffix = getenv('TEST_SQLITE_SUFFIX') ?: ($_SERVER['TEST_SQLITE_SUFFIX'] ?? '');

            if (is_string($suffix) && $suffix !== '') {
                $path = $app->databasePath('testing-'.$suffix.'.sqlite');

                if (! is_file($path)) {
                    touch($path);
                    @chmod($path, 0666);
                }

                $app['config']->set('database.connections.sqlite.database', $path);
                $app['config']->set('database.connections.central.database', $path);
            }
        }

        return $app;
    }

    protected function beforeRefreshingDatabase()
    {
        if (! RefreshDatabaseState::$migrated) {
            DemoTenantDatabase::purge();
        }
    }

    protected function afterRefreshingDatabase(): void
    {
        if (app()->environment('testing')
            && ! DemoTenantDatabase::hasSeedSnapshot()
            && DemoTenantDatabase::exists()) {
            DemoTenantDatabase::captureSeedSnapshot();
        }
    }

    /**
     * Captura o snapshot do tenant demo logo após o primeiro seed completo, antes do corpo do teste.
     * Capturar só no setUp do teste seguinte gravava junto o que o primeiro teste alterou (ex.: módulos
     * contratados), e todos os testes seguintes herdavam esse estado.
     *
     * @param  array<int, string>|string  $class
     */
    public function seed($class = 'Database\\Seeders\\DatabaseSeeder')
    {
        parent::seed($class);

        if (app()->environment('testing')
            && in_array(DatabaseSeeder::class, (array) $class, true)
            && ! DemoTenantDatabase::hasSeedSnapshot()
            && DemoTenantDatabase::exists()) {
            $tenant = tenancy()->initialized ? tenant() : null;

            DemoTenantDatabase::captureSeedSnapshot();

            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }
        }

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        if (config('database.default') === 'sqlite') {
            config([
                'database.connections.sqlite.journal_mode' => 'DELETE',
            ]);

            DB::connection()->getPdo()->exec('PRAGMA busy_timeout = 5000');

            /*
             * No teste, "central" e "sqlite" apontam para o mesmo arquivo. Usar a MESMA instância de conexão
             * (e não só o mesmo PDO) faz a central enxergar a transação aberta pelo RefreshDatabase:
             * transações aninhadas viram savepoints em vez de um BEGIN novo ("cannot start a transaction
             * within a transaction") e tudo que a central grava volta no rollback do teste.
             */
            $defaultConnection = (string) config('database.default');
            DB::purge('central');
            DB::extend('central', fn () => DB::connection($defaultConnection));
        }

        Passport::$validateKeyPermissions = false;

        $publicKeyPath = storage_path('oauth-public.key');
        $privateKeyPath = storage_path('oauth-private.key');

        if (! file_exists($publicKeyPath) || ! file_exists($privateKeyPath)) {
            Artisan::call('passport:keys', ['--force' => true]);
        }

        config([
            'passport.public_key' => file_get_contents($publicKeyPath),
            'passport.private_key' => file_get_contents($privateKeyPath),
        ]);

        if (app()->environment('testing')) {
            if (DemoTenantDatabase::hasSeedSnapshot()) {
                DemoTenantDatabase::restoreSeedSnapshot();
                DemoTenantDatabase::ensureSqliteWritable(DemoTenantDatabase::databaseName());
            } elseif (DemoTenantDatabase::exists()) {
                DemoTenantDatabase::captureSeedSnapshot();
            }
        }
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        if ($this->app->bound('db')) {
            DB::disconnect('tenant');
            DB::purge('tenant');
        }

        if ($this->app->bound(ResourceServer::class)) {
            $this->app->forgetInstance(ResourceServer::class);
        }

        parent::tearDown();
    }
}
