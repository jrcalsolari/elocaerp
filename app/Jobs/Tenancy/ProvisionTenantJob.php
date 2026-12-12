<?php

namespace App\Jobs\Tenancy;

use App\Enums\TenantProvisionStatus;
use App\Models\Tenant;
use App\Services\Tenancy\TenantMigrationProgressListener;
use App\Services\Tenancy\TenantProvisioningService;
use App\Services\Tenancy\TenantProvisionProgressReporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Exceptions\TenantDatabaseAlreadyExistsException;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Throwable;

class ProvisionTenantJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(
        public string $tenantId,
        public ?string $viewerTenantId = null,
    ) {}

    public function handle(TenantProvisioningService $provisioning): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant) {
            return;
        }

        $reporter = new TenantProvisionProgressReporter($this->tenantId, $this->viewerTenantId);

        try {
            $reporter->update(5, 'creating_database');
            $this->ensureDatabase($tenant);
            $tenant = $tenant->fresh() ?? $tenant;

            $reporter->update(15, 'migrating');
            $this->migrateWithProgress($tenant, $reporter);

            $reporter->update(92, 'seeding');
            $provisioning->bootstrapTenantDatabase($tenant);

            $reporter->update(100, 'ready', TenantProvisionStatus::Ready);
        } catch (Throwable $e) {
            $reporter->update(
                $this->currentProgress(),
                'failed',
                TenantProvisionStatus::Failed,
                $this->errorMessage($e),
            );

            throw $e;
        }
    }

    private function ensureDatabase(Tenant $tenant): void
    {
        $manager = $tenant->database()->manager();
        $databaseName = $tenant->database()->getName();

        if (is_string($databaseName) && $databaseName !== '' && $manager->databaseExists($databaseName)) {
            return;
        }

        try {
            (new CreateDatabase($tenant))->handle(app(DatabaseManager::class));
        } catch (TenantDatabaseAlreadyExistsException) {
            //
        }
    }

    private function migrateWithProgress(Tenant $tenant, TenantProvisionProgressReporter $reporter): void
    {
        TenantMigrationProgressListener::register();
        TenantMigrationProgressListener::instance()->start(
            (string) $tenant->getTenantKey(),
            $reporter,
            $this->tenantMigrationFileCount(),
        );

        try {
            Artisan::call('tenants:migrate', [
                '--tenants' => [$tenant->getTenantKey()],
            ]);
        } finally {
            TenantMigrationProgressListener::instance()->stop((string) $tenant->getTenantKey());
        }
    }

    private function tenantMigrationFileCount(): int
    {
        $paths = config('tenancy.migration_parameters.--path', [database_path('migrations/tenant')]);

        if (! is_array($paths)) {
            $paths = [$paths];
        }

        $count = 0;

        foreach ($paths as $path) {
            $count += count(glob(rtrim((string) $path, '/').'/*.php') ?: []);
        }

        return max($count, 1);
    }

    private function currentProgress(): int
    {
        $progress = Tenant::query()->whereKey($this->tenantId)->value('provision_progress');

        return is_numeric($progress) ? (int) $progress : 0;
    }

    private function errorMessage(Throwable $e): string
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $message = $current->getMessage();

            if (str_contains($message, 'Access denied')
                && (str_contains($message, 'CREATE DATABASE') || str_contains($message, '1044'))) {
                return 'O usuário MySQL da aplicação não tem permissão para criar o banco desta empresa. No Sail, conceda CREATE em bancos tenant* (veja o README).';
            }
        }

        return Str::limit($e->getMessage(), 500);
    }
}
