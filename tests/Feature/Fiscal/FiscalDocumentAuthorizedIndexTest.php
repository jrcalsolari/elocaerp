<?php

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\DemoAuthorizedFiscalSeeder;
use Database\Seeders\Demo\DemoConstructionRentalContext;
use Database\Seeders\Demo\DemoFinancialVolumeSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    config(['tenancy.database.prefix' => 'fis001w']);
    $this->seed(DatabaseSeeder::class);
});

test('seeder demo cria tipos autorizados e o index fiscal lista status autorizado', function () {
    actingAsTenantUser();

    $context = new DemoConstructionRentalContext;
    $context->mainBranch = Branch::query()->where('is_main', true)->firstOrFail();
    $context->clients = Partner::query()->where('is_client', true)->get();
    $context->suppliers = Partner::query()->where('is_supplier', true)->get();

    $seeder = new DemoFinancialVolumeSeeder;
    $seeder->seedFiscalDocuments($context);
    $seeder->seedFiscalDocuments($context);

    expect(FiscalDocument::query()->where('number', 'DEMO-NFE-001')->where('status', 'authorized')->count())->toBe(1)
        ->and(FiscalDocument::query()->where('type', FiscalDocumentType::Nfe)->where('status', 'authorized')->exists())->toBeTrue()
        ->and(FiscalDocument::query()->where('type', FiscalDocumentType::Nfse)->where('status', 'authorized')->exists())->toBeTrue()
        ->and(FiscalDocument::query()->where('type', FiscalDocumentType::Nfce)->where('status', 'authorized')->exists())->toBeTrue()
        ->and(FiscalDocument::query()->where('type', FiscalDocumentType::NfPurchase)->where('status', 'draft')->exists())->toBeTrue();

    $this->withoutVite();
    $response = $this->get(route('fiscal.documents.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Fiscal/Documents/Index')
        ->has('items.data')
        ->where('tqlSchema.values.status', function ($values) {
            $ids = collect($values)->pluck('id');

            return $ids->contains('inutilized')
                && $ids->contains('denied')
                && $ids->contains('authorized')
                && $ids->contains('imported');
        }));

    $rows = collect($response->original->getData()['page']['props']['items']['data']);

    $authorized = $rows->first(function (array $row) {
        $type = $row['type'] instanceof FiscalDocumentType
            ? $row['type']->value
            : (string) $row['type'];

        return ($row['status'] ?? null) === 'authorized'
            && in_array($type, [
                FiscalDocumentType::Nfe->value,
                FiscalDocumentType::Nfse->value,
                FiscalDocumentType::Nfce->value,
            ], true);
    });

    expect($authorized)->not->toBeNull();
});

test('seeder fiscal autorizado e idempotente e nao apaga nf compra rascunho', function () {
    actingAsTenantUser();

    $this->seed(DemoAuthorizedFiscalSeeder::class);
    $this->seed(DemoAuthorizedFiscalSeeder::class);

    expect(FiscalDocument::query()->where('number', 'DEMO-NFE-001')->where('status', 'authorized')->count())->toBe(1)
        ->and(FiscalDocument::query()->where('number', 'DEMO-NFSE-001')->where('status', 'authorized')->count())->toBe(1)
        ->and(FiscalDocument::query()->where('number', 'DEMO-NFCE-001')->where('status', 'authorized')->count())->toBe(1)
        ->and(FiscalDocument::query()->where('type', FiscalDocumentType::NfPurchase)->where('status', 'draft')->exists())->toBeTrue();
});
