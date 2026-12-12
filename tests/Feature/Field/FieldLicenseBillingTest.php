<?php

use App\Models\FieldLicenseBillingEntry;
use App\Models\FieldTechnician;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Field\FieldLicenseBillingFinancialService;
use App\Services\Field\FieldLicenseBillingFiscalService;
use App\Services\Field\FieldLicenseBillingPipelineService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    FieldLicenseBillingEntry::query()->delete();
    config(['field.license_unit_price' => 49.9]);
});

test('field:issue-license-billing cria lançamento central por tenant', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Bill Tech',
            'name' => 'Bill Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );
    });

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 10]);

    $this->artisan('field:sync-license-snapshots', ['--tenant' => 'demo'])
        ->assertSuccessful();

    $this->artisan('field:issue-license-billing', ['--skip-snapshot' => true])
        ->assertSuccessful();

    $entry = FieldLicenseBillingEntry::query()->where('tenant_id', 'demo')->first();
    expect($entry)->not->toBeNull();
    expect($entry->active_licenses)->toBeGreaterThan(0);
    expect((float) $entry->total_amount)->toBeGreaterThan(0);
});

test('billing gera conta a receber no tenant', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Fin Tech',
            'name' => 'Fin Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );
    });

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 10]);

    $this->artisan('field:sync-license-snapshots', ['--tenant' => 'demo'])->assertSuccessful();
    $this->artisan('field:issue-license-billing', ['--skip-snapshot' => true])->assertSuccessful();

    $entry = FieldLicenseBillingEntry::query()->where('tenant_id', 'demo')->firstOrFail();
    $uuid = app(FieldLicenseBillingFinancialService::class)->issueReceivableForEntry($entry);

    expect($uuid)->not->toBeEmpty();
    $entry->refresh();
    expect($entry->status)->toBe('invoiced');
    expect($entry->tenant_financial_title_uuid)->toBe($uuid);

    withTenant(function () use ($uuid) {
        expect(FinancialTitle::query()->where('uuid', $uuid)->exists())->toBeTrue();
    });
});

test('billing gera rascunho NFS-e vinculado ao título', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'NFS Tech',
            'name' => 'NFS Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );
    });

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 10]);

    $this->artisan('field:sync-license-snapshots', ['--tenant' => 'demo'])->assertSuccessful();
    $this->artisan('field:issue-license-billing', ['--skip-snapshot' => true])->assertSuccessful();

    $entry = FieldLicenseBillingEntry::query()->where('tenant_id', 'demo')->firstOrFail();
    app(FieldLicenseBillingFinancialService::class)->issueReceivableForEntry($entry);

    $fiscalUuid = app(FieldLicenseBillingFiscalService::class)->issueNfseForEntry($entry->fresh());
    expect($fiscalUuid)->not->toBeEmpty();

    withTenant(function () use ($fiscalUuid) {
        $doc = FiscalDocument::query()->where('uuid', $fiscalUuid)->first();
        expect($doc)->not->toBeNull();
        expect($doc->type->value)->toBe('nfse');
    });
});

test('pipeline gera título e NFS-e em um passo', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Pipe Tech',
            'name' => 'Pipe Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );
    });

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 10]);

    $this->artisan('field:sync-license-snapshots', ['--tenant' => 'demo'])->assertSuccessful();
    $this->artisan('field:issue-license-billing', ['--skip-snapshot' => true])->assertSuccessful();

    $entry = FieldLicenseBillingEntry::query()->where('tenant_id', 'demo')->firstOrFail();
    $updated = app(FieldLicenseBillingPipelineService::class)->processEntry($entry, true, true, false);

    expect($updated->tenant_financial_title_uuid)->not->toBeNull();
    expect($updated->tenant_fiscal_document_uuid)->not->toBeNull();
});

test('master acessa tela de faturamento Field', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    $this->actingAs($master)
        ->get(route('platform.field-billing.index'))
        ->assertOk();
});

test('master executa fluxo completo de billing por POST', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Post Tech',
            'name' => 'Post Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );
    });

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 10]);

    $this->artisan('field:sync-license-snapshots', ['--tenant' => 'demo'])->assertSuccessful();
    $this->artisan('field:issue-license-billing', ['--skip-snapshot' => true])->assertSuccessful();

    $entry = FieldLicenseBillingEntry::query()->where('tenant_id', 'demo')->firstOrFail();
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    $this->actingAs($master)
        ->post(route('platform.field-billing.process-full', $entry))
        ->assertRedirect();

    $entry->refresh();
    expect($entry->tenant_financial_title_uuid)->not->toBeNull();
    expect($entry->tenant_fiscal_document_uuid)->not->toBeNull();
});
