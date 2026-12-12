<?php

namespace App\Tenancy\Bootstrappers;

use App\Services\Organization\TenantMailSettingService;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;

class TenantMailConfigBootstrapper implements TenancyBootstrapper
{
    /** @var array<string, mixed> */
    private array $original = [];

    public function bootstrap(Tenant $tenant): void
    {
        $this->original = [
            'mail.default' => config('mail.default'),
            'mail.mailers.smtp.transport' => config('mail.mailers.smtp.transport'),
            'mail.mailers.smtp.host' => config('mail.mailers.smtp.host'),
            'mail.mailers.smtp.port' => config('mail.mailers.smtp.port'),
            'mail.mailers.smtp.username' => config('mail.mailers.smtp.username'),
            'mail.mailers.smtp.password' => config('mail.mailers.smtp.password'),
            'mail.mailers.smtp.scheme' => config('mail.mailers.smtp.scheme'),
            'mail.from.address' => config('mail.from.address'),
            'mail.from.name' => config('mail.from.name'),
        ];

        if ($tenant instanceof TenantWithDatabase) {
            $databaseName = $tenant->database()->getName();

            if (! is_string($databaseName) || $databaseName === '' || ! $tenant->database()->manager()->databaseExists($databaseName)) {
                return;
            }
        }

        app(TenantMailSettingService::class)->apply();
    }

    public function revert(): void
    {
        if ($this->original === []) {
            return;
        }

        config($this->original);
        Mail::purge('smtp');
        $this->original = [];
    }
}
