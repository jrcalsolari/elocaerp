<?php

use App\Construtor\Agents\ConstrutorRuntimeSpec;

it('runtime spec forbids blaming api for actions and reload', function () {
    $spec = ConstrutorRuntimeSpec::toPrompt();

    expect($spec)->toContain('type": "actions"')
        ->and($spec)->toContain('recarrega todas as tabelas')
        ->and($spec)->toContain('Precisa recarregar a página');
});

it('runtime spec documents patch and lovable behavior rules', function () {
    $spec = ConstrutorRuntimeSpec::toPrompt();

    expect($spec)->toContain('mode=patch')
        ->and($spec)->toContain('toggleUi')
        ->and($spec)->toContain('impossible=true');
});
