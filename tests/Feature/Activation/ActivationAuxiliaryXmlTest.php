<?php

use App\Enums\ActivationFileState;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationProjectService;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

dataset('auxiliary_xml_cases', [
    'inutilização' => [
        '<?xml version="1.0"?><ProcInutNFe xmlns="http://www.portalfiscal.inf.br/nfe"><inutNFe versao="4.00"><infInut Id="ID35123456789000122600000001234567890123456789012"><tpAmb>1</tpAmb></infInut></inutNFe></ProcInutNFe>',
        ActivationXmlDocumentClassifier::KIND_INUTILIZATION,
    ],
    'cancelamento' => [
        '<?xml version="1.0"?><procEventoNFe xmlns="http://www.portalfiscal.inf.br/nfe"><evento><infEvento><tpEvento>110111</tpEvento></infEvento></evento></procEventoNFe>',
        ActivationXmlDocumentClassifier::KIND_EVENT_CANCEL,
    ],
    'carta de correção' => [
        '<?xml version="1.0"?><procEventoNFe xmlns="http://www.portalfiscal.inf.br/nfe"><evento><infEvento><tpEvento>110110</tpEvento></infEvento></evento></procEventoNFe>',
        ActivationXmlDocumentClassifier::KIND_EVENT_CCE,
    ],
]);

test('classificador reconhece xml auxiliar', function (string $xml, string $expectedKind) {
    $result = ActivationXmlDocumentClassifier::classify($xml);

    expect($result['kind'])->toBe($expectedKind)
        ->and(ActivationXmlDocumentClassifier::isSkippedKind($expectedKind))->toBeTrue();
})->with('auxiliary_xml_cases');

test('pipeline marca xml auxiliar como ignorado sem erro', function (string $xml, string $expectedKind) {
    withTenant(function () use ($xml, $expectedKind) {
        $project = app(ActivationProjectService::class)->create(['name' => 'Aux'], auth()->id());
        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('aux.xml', $xml),
            processSynchronously: true,
        );

        expect($file->state)->toBe(ActivationFileState::Skipped)
            ->and($file->classification['detected_kind'] ?? null)->toBe($expectedKind)
            ->and($file->error_message)->not->toBeNull();
    });
})->with('auxiliary_xml_cases');

test('xml desconhecido continua em erro', function () {
    $xml = '<?xml version="1.0"?><root><foo>bar</foo></root>';
    $result = ActivationXmlDocumentClassifier::classify($xml);

    expect($result['kind'])->toBe(ActivationXmlDocumentClassifier::KIND_UNKNOWN)
        ->and(ActivationXmlDocumentClassifier::isSkippedKind($result['kind']))->toBeFalse();

    withTenant(function () use ($xml) {
        $project = app(ActivationProjectService::class)->create(['name' => 'Bad'], auth()->id());
        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('bad.xml', $xml),
            processSynchronously: true,
        );

        expect($file->state)->toBe(ActivationFileState::Error);
    });
});
