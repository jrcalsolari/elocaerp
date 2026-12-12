<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalKind;
use App\Models\ActivationFile;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationNfeNormalizer;
use App\Services\Activation\ActivationProjectService;
use App\Services\Activation\ActivationStructuralValidator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationRealXmlCorpus.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function ensureItatingaIssuerBranch(): void
{
    Branch::query()->firstOrCreate(
        ['document_digits' => '50355890000122'],
        [
            'name' => 'Lopes e Oliveira Itatinga Ltda',
            'document' => '50355890000122',
            'trade_name' => 'Sao Caetano Materiais para Construcao',
            'active' => true,
            'is_main' => true,
        ],
    );
}

test('corpus local de NF-e reais normaliza e valida amostra', function () {
    $dir = activationRealXmlCorpusDirectory();

    if ($dir === null) {
        test()->markTestSkipped(
            'Corpus de XML não encontrado. Copie XMLs para tests/fixtures/nfe/local-corpus ou defina ACTIVATION_REAL_XML_DIR.',
        );
    }

    $files = activationRealXmlCorpusFiles($dir, min(8, activationRealXmlCorpusLimit()));
    expect($files)->not->toBeEmpty();

    withTenant(function () use ($files) {
        ensureItatingaIssuerBranch();

        $normalizer = app(ActivationNfeNormalizer::class);
        $validator = app(ActivationStructuralValidator::class);
        $parseErrors = [];
        $validationErrors = [];

        foreach ($files as $path) {
            $basename = basename($path);

            try {
                $normalized = $normalizer->normalize(file_get_contents($path));
                expect(strlen((string) ($normalized['document']['access_key'] ?? '')))->toBe(44);
            } catch (Throwable $exception) {
                $parseErrors[$basename] = $exception->getMessage();

                continue;
            }

            $validation = $validator->validate($normalized);

            if ($validation !== []) {
                $validationErrors[$basename] = $validation;
            }
        }

        expect($parseErrors)->toBeEmpty(
            'Falha ao parsear XML: '.json_encode($parseErrors, JSON_UNESCAPED_UNICODE),
        );

        $validationFailRate = count($validationErrors) / max(1, count($files));
        expect($validationFailRate)->toBeLessThan(0.15, json_encode($validationErrors, JSON_UNESCAPED_UNICODE));
    });
})->group('activation-corpus');

test('corpus local efetiva lote no pipeline do ativador', function () {
    $dir = activationRealXmlCorpusDirectory();

    if ($dir === null) {
        test()->markTestSkipped(
            'Corpus de XML não encontrado. Crie o symlink tests/fixtures/nfe/external-corpus ou defina ACTIVATION_REAL_XML_DIR.',
        );
    }

    $limit = activationRealXmlCorpusLimit();
    $paths = activationRealXmlCorpusFiles($dir, $limit);

    withTenant(function () use ($paths, $limit) {
        ensureItatingaIssuerBranch();

        $fiscalBefore = FiscalDocument::query()->count();

        $project = app(ActivationProjectService::class)->create([
            'name' => 'Corpus março/2026 ('.$limit.' arquivos)',
        ], auth()->id());

        $pipeline = app(ActivationFilePipelineService::class);
        $effected = 0;
        $errors = [];

        foreach ($paths as $path) {
            $basename = basename($path);
            $pipeline->receive(
                $project,
                UploadedFile::fake()->createWithContent($basename, file_get_contents($path)),
            );

            $file = ActivationFile::query()
                ->where('activation_project_id', $project->id)
                ->where('original_name', $basename)
                ->first();

            if ($file === null) {
                $errors[$basename] = 'arquivo não persistido';

                continue;
            }

            if ($file->state === ActivationFileState::Effected) {
                $effected++;
            } else {
                $errors[$basename] = $file->error_message ?? $file->state->value;
            }
        }

        $successRate = count($paths) > 0 ? $effected / count($paths) : 0;

        expect($successRate)->toBeGreaterThanOrEqual(0.9, json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))
            ->and(FiscalDocument::query()->count())->toBeGreaterThanOrEqual($fiscalBefore + (int) floor($effected * 0.9));

        expect($project->proposals()->where('kind', ActivationProposalKind::Partner)->exists())->toBeTrue();
        expect($project->proposals()->where('kind', ActivationProposalKind::CommercialDocument)->exists())->toBeTrue();
    });
})->group('activation-corpus');
