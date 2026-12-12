<?php

it('traduz mensagens padrão de validação para português', function () {
    app()->setLocale('pt_BR');

    $validator = validator(['document' => ''], ['document' => 'required']);

    expect($validator->errors()->first('document'))
        ->toBe('O campo CPF/CNPJ é obrigatório.')
        ->not->toContain('The document field');
});

it('usa locale pt_BR por padrão na aplicação', function () {
    expect(config('app.locale'))->toBe('pt_BR');
});
