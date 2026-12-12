<?php

use App\Services\Activation\Specialists\ActivationDiagnosisSpecialistBoard;
use App\Services\Activation\Specialists\CstDiagnosisReviewer;
use App\Services\Activation\Specialists\CstDiagnosisSpecialist;
use App\Services\Activation\Specialists\DocumentDiagnosisReviewer;
use App\Services\Activation\Specialists\DocumentDiagnosisSpecialist;
use App\Services\Activation\Specialists\IbsCbsDiagnosisReviewer;
use App\Services\Activation\Specialists\IbsCbsDiagnosisSpecialist;
use App\Services\Activation\Specialists\NcmDiagnosisReviewer;
use App\Services\Activation\Specialists\NcmDiagnosisSpecialist;
use App\Services\Activation\Specialists\RateDiagnosisReviewer;
use App\Services\Activation\Specialists\RateDiagnosisSpecialist;
use App\Services\Activation\Specialists\TaxConsistencyDiagnosisReviewer;
use App\Services\Activation\Specialists\TaxConsistencyDiagnosisSpecialist;

function specialistBoard(): ActivationDiagnosisSpecialistBoard
{
    return new ActivationDiagnosisSpecialistBoard(
        new NcmDiagnosisSpecialist,
        new NcmDiagnosisReviewer,
        new CstDiagnosisSpecialist,
        new CstDiagnosisReviewer,
        new RateDiagnosisSpecialist,
        new RateDiagnosisReviewer,
        new IbsCbsDiagnosisSpecialist,
        new IbsCbsDiagnosisReviewer,
        new TaxConsistencyDiagnosisSpecialist,
        new TaxConsistencyDiagnosisReviewer,
        new DocumentDiagnosisSpecialist,
        new DocumentDiagnosisReviewer,
    );
}

test('cada especialista dá o próprio veredito e não mistura o assunto', function () {
    $board = specialistBoard()->compose(
        [
            [
                'code' => '65061010',
                'occurrences' => 4,
                'missing_in_catalog' => true,
                'suggested_code' => '65061000',
                'evidence' => 'A subposição ficou com um único item vigente: 65061000.',
            ],
            [
                'code' => '39239090',
                'occurrences' => 2,
                'missing_in_catalog' => true,
                'evidence' => 'A descrição não bastou.',
            ],
            [
                'code' => '25232910',
                'occurrences' => 10,
                'missing_in_catalog' => false,
            ],
        ],
        [
            [
                'code' => 'tax_statute_review',
                'message' => 'CST/CSOSN de ICMS 77 não existe na tabela oficial. O grupo não herda esse código. Ocorrências no lote: 3.',
            ],
            [
                'code' => 'tax_statute_review',
                'message' => 'CST 01 de PIS é operação tributável com alíquota básica, mas o XML veio sem percentual. A alíquota não foi inventada. Ocorrências no lote: 9.',
            ],
            [
                'code' => 'tax_statute_review',
                'message' => 'Par IBS/CBS 999 + 999999 não existe no catálogo oficial. O grupo não herda essa classificação. Ocorrências no lote: 1.',
            ],
            [
                'code' => 'intra_batch_tax_variance',
                'title' => 'Perfil tributário divergente no lote',
                'message' => 'Mesmo produto com duas alíquotas de ICMS na UF SP.',
            ],
        ],
        [
            [
                'phase' => 'xml_intrinsic',
                'code' => 'ncm_unknown',
                'title' => 'NCM não encontrado na tabela',
                'message' => 'Não deve aparecer na coerência da nota.',
            ],
            [
                'phase' => 'xml_intrinsic',
                'code' => 'cfop_tp_nf',
                'title' => 'CFOP incoerente com tipo da nota',
                'message' => 'CFOP 5102 parece incompatível com tpNF=0.',
                'severity' => 'medium',
            ],
        ],
    );

    $byKey = collect($board['specialists'])->keyBy('key');

    expect($byKey['ncm']['verdict'])->toBe('attention')
        ->and($byKey['ncm']['items'][0]['title'])->toBe('65061010 → 65061000')
        ->and($byKey['ncm']['items'][1]['title'])->toContain('39239090')
        ->and($byKey['cst']['verdict'])->toBe('attention')
        ->and($byKey['cst']['items'])->toHaveCount(1)
        ->and($byKey['rates']['items'][0]['title'])->toContain('não inventada')
        ->and($byKey['ibs_cbs']['verdict'])->toBe('attention')
        ->and($byKey['consistency']['verdict'])->toBe('attention')
        ->and($byKey['document']['items'])->toHaveCount(1)
        ->and($byKey['document']['items'][0]['title'])->toContain('CFOP')
        ->and($byKey['ncm']['reviewer']['agrees'])->toBeTrue()
        ->and($byKey['cst']['reviewer']['agrees'])->toBeTrue()
        ->and($byKey['rates']['reviewer']['agrees'])->toBeTrue()
        ->and($board['headline'])->toContain('especialista');
});

test('revisor de NCM barra sucessor cuja evidência não cita o código', function () {
    $rows = (new NcmDiagnosisReviewer)->gate([
        [
            'code' => '65061010',
            'missing_in_catalog' => true,
            'suggested_code' => '65061000',
            'evidence' => 'Troca sugerida sem citar o código oficial.',
        ],
    ]);

    expect($rows[0])->not->toHaveKey('suggested_code')
        ->and($rows[0]['reviewer_withheld'])->toBeTrue();
});

test('revisor de CST recusa parecer que esconde código inexistente', function () {
    $review = (new CstDiagnosisReviewer)->check(
        [[
            'code' => 'tax_statute_review',
            'message' => 'CST/CSOSN de ICMS 77 não existe na tabela oficial. O grupo não herda esse código.',
        ]],
        [
            'verdict' => 'clear',
            'issue_count' => 0,
            'unresolved_count' => 0,
            'items' => [],
        ],
    );

    expect($review['agrees'])->toBeFalse();
});

test('lote sem divergência deixa todos os especialistas conferidos', function () {
    $board = specialistBoard()->compose(
        [
            ['code' => '25232910', 'occurrences' => 3, 'missing_in_catalog' => false],
        ],
        [],
        [],
    );

    expect(collect($board['specialists'])->pluck('verdict')->unique()->all())->toBe(['clear'])
        ->and($board['headline'])->toContain('Nada no XML contradiz');
});
