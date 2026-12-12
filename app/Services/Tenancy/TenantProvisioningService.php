<?php

namespace App\Services\Tenancy;

use App\Enums\TenantPersonType;
use App\Enums\TenantProvisionStatus;
use App\Jobs\Tenancy\ProvisionTenantJob;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Field\FieldLicenseService;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Organization\TenantSettingService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Database\Seeders\TenantBootstrapSeeder;
use Database\Seeders\TenantRolesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TenantProvisioningService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Tenant
    {
        $tenant = DB::connection('central')->transaction(function () use ($data) {
            $tenantId = Str::lower((string) $data['id']);
            $documentDigits = BrazilianInputNormalizer::digitsOnly((string) $data['document']);
            $personType = TenantPersonType::from((string) $data['person_type']);

            $tenant = Tenant::withoutEvents(function () use ($tenantId, $data, $personType, $documentDigits) {
                return Tenant::query()->create([
                    'id' => $tenantId,
                    'name' => $data['name'],
                    'trade_name' => $data['trade_name'] ?? null,
                    'person_type' => $personType,
                    'document' => BrazilianInputNormalizer::formatForPreview('document', $data['document'], $personType->value)
                        ?? $data['document'],
                    'document_digits' => $documentDigits,
                    'phone' => BrazilianInputNormalizer::formatPhone(
                        BrazilianInputNormalizer::normalizePhone((string) $data['phone']) ?? ''
                    ) ?? $data['phone'],
                    'email' => $data['email'] ?? null,
                    'address' => $this->normalizeAddress($data['address'] ?? []),
                    'provision_status' => TenantProvisionStatus::Pending,
                    'provision_progress' => 0,
                    'provision_step' => 'queued',
                    'provision_error' => null,
                    'security_mfa_methods' => $this->normalizeMfaMethods($data['mfa_methods'] ?? []),
                    'field_max_technician_licenses' => $this->normalizeFieldLicenseCap($data['field_max_technician_licenses'] ?? null),
                ]);
            });

            $domainSuffix = config('tenancy.tenant_domain_suffix', 'localhost');
            $tenant->domains()->create([
                'domain' => "{$tenantId}.{$domainSuffix}",
            ]);

            $admin = $this->resolveAdminUser($data);
            $tenant->users()->syncWithoutDetaching([$admin->id]);

            return $tenant;
        });

        ProvisionTenantJob::dispatch(
            (string) $tenant->getTenantKey(),
            tenancy()->initialized ? (string) tenant('id') : null,
        );

        return $tenant->fresh(['domains']);
    }

    public function bootstrapTenantDatabase(Tenant $tenant): void
    {
        $tenant->run(function () use ($tenant) {
            (new TenantBootstrapSeeder)->run();

            $settings = app(TenantSettingService::class);
            $settings->set(
                TenantSettingService::TIMEZONE,
                TenantSettingService::DEFAULT_TIMEZONE,
            );
            $settings->syncMfaMethods($this->normalizeMfaMethods($tenant->security_mfa_methods ?? []));
            app(CompanyOnboardingService::class)->initializePendingTenant();
            $this->syncFieldLicenseCapToTenant($tenant);
        });

        app(TenantMemberSyncService::class)->backfillTenant($tenant);

        app(TenantRolesSeeder::class)->seedForTenant($tenant->getKey());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Tenant $tenant, array $data): Tenant
    {
        return DB::connection('central')->transaction(function () use ($tenant, $data) {
            $documentDigits = BrazilianInputNormalizer::digitsOnly((string) $data['document']);
            $personType = TenantPersonType::from((string) $data['person_type']);

            $tenant->update([
                'name' => $data['name'],
                'trade_name' => $data['trade_name'] ?? null,
                'person_type' => $personType,
                'document' => BrazilianInputNormalizer::formatForPreview('document', $data['document'], $personType->value)
                    ?? $data['document'],
                'document_digits' => $documentDigits,
                'phone' => BrazilianInputNormalizer::formatPhone(
                    BrazilianInputNormalizer::normalizePhone((string) $data['phone']) ?? ''
                ) ?? $data['phone'],
                'email' => $data['email'] ?? null,
                'address' => $this->normalizeAddress($data['address'] ?? []),
            ]);

            if ($tenant->isProvisionReady()) {
                $tenant->run(function () use ($tenant) {
                    Branch::query()
                        ->where('is_main', true)
                        ->update([
                            'name' => 'Matriz',
                            'trade_name' => $tenant->trade_name ?: $tenant->name,
                            'document' => $tenant->document,
                            'document_digits' => $tenant->document_digits,
                            'email' => $tenant->email,
                            'phone' => $tenant->phone,
                            'address' => $tenant->address,
                        ]);
                });
            }

            if (array_key_exists('mfa_methods', $data)) {
                $tenant->update([
                    'security_mfa_methods' => $this->normalizeMfaMethods($data['mfa_methods'] ?? []),
                ]);
            }

            if (array_key_exists('field_max_technician_licenses', $data)) {
                $tenant->update([
                    'field_max_technician_licenses' => $this->normalizeFieldLicenseCap($data['field_max_technician_licenses']),
                ]);
            }

            if ($tenant->isProvisionReady() && array_key_exists('mfa_methods', $data)) {
                $tenant->run(function () use ($data) {
                    app(TenantSettingService::class)->syncMfaMethods(
                        $this->normalizeMfaMethods($data['mfa_methods'] ?? []),
                    );
                });
            }

            if ($tenant->isProvisionReady() && array_key_exists('field_max_technician_licenses', $data)) {
                $tenant->run(function () use ($tenant) {
                    $this->syncFieldLicenseCapToTenant($tenant->fresh());
                });
            }

            return $tenant->fresh(['domains']);
        });
    }

    /**
     * @return list<string>
     */
    private function normalizeFieldLicenseCap(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }

    private function syncFieldLicenseCapToTenant(Tenant $tenant): void
    {
        app(TenantSettingService::class)->set(
            FieldLicenseService::SETTING_MAX_LICENSES,
            $tenant->field_max_technician_licenses === null ? null : (int) $tenant->field_max_technician_licenses,
        );
    }

    /**
     * @return list<string>
     */
    private function normalizeMfaMethods(mixed $methods): array
    {
        if (! is_array($methods)) {
            return [];
        }

        $allowed = ['email', 'totp'];

        return array_values(array_unique(array_intersect($allowed, $methods)));
    }

    /**
     * Remove o cadastro central, papéis Spatie do time e o banco do tenant
     * (pipeline stancl TenantDeleted → DeleteDatabase).
     *
     * @return array{was_current: bool, name: string, id: string}
     */
    public function delete(Tenant $tenant): array
    {
        $tenantId = (string) $tenant->getTenantKey();
        $name = (string) $tenant->name;
        $wasCurrent = tenancy()->initialized && (string) tenant('id') === $tenantId;

        if ($wasCurrent) {
            tenancy()->end();
            DB::disconnect('tenant');
            DB::purge('tenant');
        }

        $manager = $tenant->database()->manager();
        $databaseName = $tenant->database()->getName();

        try {
            $tenant->delete();

            if (is_string($databaseName) && $databaseName !== '' && $manager->databaseExists($databaseName)) {
                $manager->deleteDatabase($tenant);
            }
        } catch (Throwable $e) {
            throw $this->wrapDeleteFailure($e);
        }

        return [
            'was_current' => $wasCurrent,
            'name' => $name,
            'id' => $tenantId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveAdminUser(array $data): User
    {
        $email = Str::lower(trim((string) $data['admin_email']));

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            return $existing;
        }

        $user = new User;
        $user->forceFill([
            'name' => $data['admin_name'],
            'email' => $email,
            'password' => (string) $data['admin_password'],
            'email_verified_at' => now(),
            'is_master' => false,
        ])->save();

        return $user;
    }

    private function wrapDeleteFailure(Throwable $e): Throwable
    {
        if (! $this->isTenantDatabasePrivilegeError($e, 'DROP DATABASE')) {
            return $e;
        }

        report($e);

        return ValidationException::withMessages([
            'id' => 'O usuário MySQL da aplicação não tem permissão para excluir o banco desta empresa. No Sail, conceda CREATE/DROP em bancos tenant* (veja o README).',
        ]);
    }

    private function isTenantDatabasePrivilegeError(Throwable $e, string $statement): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            $message = $e->getMessage();

            if (str_contains($message, 'Access denied')
                && (str_contains($message, $statement) || str_contains($message, '1044'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function normalizeAddress(array $address): array
    {
        $zipDigits = BrazilianInputNormalizer::normalizeCep($address['zip_code'] ?? null);

        return [
            'street' => trim((string) ($address['street'] ?? '')),
            'number' => trim((string) ($address['number'] ?? '')),
            'complement' => trim((string) ($address['complement'] ?? '')) ?: null,
            'neighborhood' => trim((string) ($address['neighborhood'] ?? '')),
            'city' => trim((string) ($address['city'] ?? '')),
            'state' => Str::upper(trim((string) ($address['state'] ?? ''))),
            'zip_code' => $zipDigits,
            'ibge_code' => trim((string) ($address['ibge_code'] ?? '')) ?: null,
        ];
    }
}
