<?php

use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Models\PrintLayout;
use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use App\Services\PrintLayouts\Assemblers\InvoiceAssembler;
use App\Services\PrintLayouts\PrintLayoutService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('public');
});

test('upload de logotipo persiste e alimenta empresa.logo nos layouts', function () {
    actingAsTenantUser();

    $file = UploadedFile::fake()->image('logo.png', 320, 120);

    $this->post(route('settings.general.logo.store'), [
        'company_logo' => $file,
    ])->assertRedirect();

    withTenant(function () {
        $service = app(CompanyLogoService::class);

        expect($service->url())->toContain('/tenancy/assets/branding/logo.');
        expect(Storage::disk(config('filesystems.uploads_disk'))->exists($service->storedPath()))->toBeTrue();
        expect(app(TenantSettingService::class)->get(CompanyLogoService::SETTING_KEY))->not->toBeNull();
    });
});

test('remover logotipo limpa tenant_settings e arquivo', function () {
    actingAsTenantUser();

    $file = UploadedFile::fake()->image('logo.png');

    $this->post(route('settings.general.logo.store'), [
        'company_logo' => $file,
    ])->assertRedirect();

    $this->delete(route('settings.general.logo.destroy'))->assertRedirect();

    withTenant(function () {
        $service = app(CompanyLogoService::class);

        expect($service->url())->toBeNull();
        expect(app(TenantSettingService::class)->get(CompanyLogoService::SETTING_KEY))->toBeNull();
    });
});

test('pré-visualização de layout inclui logotipo configurado', function () {
    actingAsTenantUser();

    $this->post(route('settings.general.logo.store'), [
        'company_logo' => UploadedFile::fake()->image('logo.png'),
    ]);

    $layout = withTenant(function () {
        app(PrintLayoutService::class)->ensureDefaults();

        return PrintLayout::query()->where('document_type', 'invoice')->firstOrFail();
    });

    $response = $this->get(route('settings.print-layouts.preview', $layout));
    $response->assertOk();
    expect($response->getContent())->toMatch('/data:image\\/(png|jpeg|gif);base64,|tenancy\\/assets\\/branding\\/logo\\./');
});

test('assembler de impressão inclui url do logotipo em empresa e filial', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(CompanyLogoService::class)->store(UploadedFile::fake()->image('logo.png'));

        $title = FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable->value,
            'status' => 'open',
            'description' => 'Fatura teste logo',
            'amount' => 100,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $context = app(InvoiceAssembler::class)->fromTitle($title);

        expect($context['empresa']['logo'])->toMatch('/^data:image\\/(png|jpeg|gif);base64,/');
        expect($context['filial']['logo'])->toMatch('/^data:image\\/(png|jpeg|gif);base64,/');
    });
});

test('hub de relatórios inclui logotipo no print html e no pdf', function () {
    actingAsTenantUser();

    $this->post(route('settings.general.logo.store'), [
        'company_logo' => UploadedFile::fake()->image('logo.png', 120, 48),
    ]);

    $print = $this->get(route('platform.report-hub.print', 'cadastros.servicos'));
    $print->assertOk();
    expect($print->getContent())->toMatch('/data:image\\/(png|jpeg|gif);base64,|tenancy\\/assets\\/branding\\/logo\\./');

    $pdf = $this->get(route('platform.report-hub.export', [
        'reportId' => 'cadastros.servicos',
        'format' => 'pdf',
    ]));
    $pdf->assertOk();
    expect($pdf->getContent())->toContain('/Subtype /Image');
});
