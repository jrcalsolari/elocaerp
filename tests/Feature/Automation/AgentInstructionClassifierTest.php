<?php

use App\Services\Automation\Agents\AgentInstructionClassifier;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

it('detecta necessidade de internet nas instruções', function () {
    $classifier = app(AgentInstructionClassifier::class);

    $result = $classifier->classify('Consulte o site da transportadora e atualize o cadastro.');

    expect($result['internet_access'])->toBeTrue();
    expect($result['needs_connection'])->toBeFalse();
});

it('detecta necessidade de conexão para apis externas', function () {
    $classifier = app(AgentInstructionClassifier::class);

    $result = $classifier->classify('Enviar a venda para a API externa quando for aprovada.');

    expect($result['needs_connection'])->toBeTrue();
});
