<?php

use App\Http\Requests\Financial\StoreFinancialTitleRequest;
use App\Http\Requests\Partner\StorePartnerRequest;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Reports\ReportCatalog;
use App\Services\Commercial\DocumentStatusIntervalRecorder;

test('campos críticos de cadastro estão nas regras de persistência', function () {
    expect(array_key_exists('birth_date', (new StorePartnerRequest)->baseRules()))->toBeTrue();
    expect(array_key_exists('commission_percent', (new StoreServiceRequest)->rules()))->toBeTrue();
    $titleRequest = new StoreFinancialTitleRequest;
    $titleRules = (new ReflectionMethod($titleRequest, 'baseRules'))->invoke($titleRequest);
    expect(array_key_exists('competence_date', $titleRules))->toBeTrue();
    expect(array_key_exists('notes', $titleRules))->toBeTrue();
});

test('relatórios de paridade usam engine ou preset coerente', function () {
    expect(ReportCatalog::find('contratos.servicos'))->toBeNull();
    expect(ReportCatalog::find('contratos.assinaturas'))->toBeNull();
    expect(ReportCatalog::findOrFail('contratos.devolucoes_produtos')->engine)->toBe('operational_return');
    expect(ReportCatalog::findOrFail('financeiro.comissao_vendedores')->option('preset'))->toBe('comissao_financeiro');
    expect(class_exists(DocumentStatusIntervalRecorder::class))->toBeTrue();
});
