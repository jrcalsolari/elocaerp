<?php

use App\Enums\ActivationFileState;
use App\Models\Branch;
use App\Services\Activation\ActivationCteNormalizer;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationMdfeNormalizer;
use App\Services\Activation\ActivationNfseNormalizer;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('normalizer NFS-e ABRASF produz participantes e serviço', function () {
    config(['activation.parsers.nfse' => true]);

    $xml = file_get_contents(base_path('tests/fixtures/activation/nfse/abrasf-sample.xml'));
    $normalized = app(ActivationNfseNormalizer::class)->normalize($xml);

    expect($normalized['document']['document_kind'])->toBe('nfse_municipal')
        ->and($normalized['items'][0]['description'])->toContain('Manutencao')
        ->and($normalized['participants']['issuer']['document'])->toContain('72708896008');
});

test('pipeline faz staging de NFS-e quando parser ativo', function () {
    config(['activation.defer_erp_commit' => true, 'activation.parsers.nfse' => true]);

    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/activation/nfse/abrasf-sample.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'NFSe'], auth()->id());
        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('nfse.xml', $xml),
        );

        expect($file->state)->toBe(ActivationFileState::Staged);
    });
});

test('normalizer CT-e extrai chave e referências de NF-e', function () {
    config(['activation.parsers.cte' => true]);

    $xml = file_get_contents(base_path('tests/fixtures/activation/cte/cte-minimal.xml'));
    $normalized = app(ActivationCteNormalizer::class)->normalize($xml);

    expect(strlen($normalized['document']['access_key']))->toBe(44)
        ->and($normalized['references'])->toHaveCount(1);
});

test('pipeline faz staging de CT-e quando parser ativo', function () {
    config(['activation.defer_erp_commit' => true, 'activation.parsers.cte' => true]);

    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/activation/cte/cte-minimal.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'CTe'], auth()->id());
        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('cte.xml', $xml),
        );

        expect($file->state)->toBe(ActivationFileState::Staged);
    });
});

test('normalizer MDF-e lista chaves NF-e vinculadas', function () {
    $xml = file_get_contents(base_path('tests/fixtures/activation/mdfe/mdfe-minimal.xml'));
    $normalized = app(ActivationMdfeNormalizer::class)->normalize($xml);

    expect(strlen($normalized['document']['access_key']))->toBe(44)
        ->and($normalized['references'])->toHaveCount(2);
});

test('pipeline faz staging de MDF-e no parser V1', function () {
    config(['activation.defer_erp_commit' => true, 'activation.parsers.mdfe' => true]);

    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/activation/mdfe/mdfe-minimal.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'MDFe'], auth()->id());
        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('mdfe.xml', $xml),
        );

        expect($file->state)->toBe(ActivationFileState::Staged)
            ->and($file->normalized['references'] ?? [])->toHaveCount(2);
    });
});
