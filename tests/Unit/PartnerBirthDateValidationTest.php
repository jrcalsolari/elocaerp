<?php

use App\Enums\PartnerType;
use App\Http\Requests\Partner\Role\UpdateClientPartnerRequest;
use App\Http\Requests\Partner\UpdatePartnerRequest;
use App\Models\Partner;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\ProhibitedIf;

test('regra birth_date em cadastro por papel usa o FormRequest real, não instância vazia de UpdatePartnerRequest', function () {
    $partner = new Partner([
        'type' => PartnerType::Pf,
        'is_client' => true,
        'name' => 'Antonio Teste',
    ]);
    $partner->id = '01test-partner-pf-client';

    $request = UpdateClientPartnerRequest::create(
        '/partners/clients/'.$partner->id,
        'PUT',
        [
            'type' => 'pf',
            'name' => 'Antonio Teste',
            'birth_date' => '1988-12-01',
        ],
    );

    $request->setRouteResolver(function () use ($partner) {
        $route = new Route('PUT', '/partners/clients/{partner}', []);
        $route->setParameter('partner', $partner);

        return $route;
    });

    $rules = [
        'birth_date' => [
            'nullable',
            'date',
            'before_or_equal:today',
            Rule::prohibitedIf(fn () => (function () use ($request) {
                $method = new ReflectionMethod($request, 'birthDateProhibitedUnlessPf');

                return $method->invoke($request);
            })()),
        ],
    ];

    $validator = Validator::make($request->all(), $rules);

    expect($validator->fails())->toBeFalse('Erros: '.json_encode($validator->errors()->toArray()));
});

test('birth_date proibido quando tipo efetivo não é PF', function () {
    $partner = new Partner([
        'type' => PartnerType::Pj,
        'is_client' => true,
        'name' => 'Empresa Teste',
    ]);
    $partner->id = '01test-partner-pj-client';

    $request = UpdateClientPartnerRequest::create(
        '/partners/clients/'.$partner->id,
        'PUT',
        [
            'type' => 'pj',
            'name' => 'Empresa Teste',
            'birth_date' => '1988-12-01',
        ],
    );

    $request->setRouteResolver(function () use ($partner) {
        $route = new Route('PUT', '/partners/clients/{partner}', []);
        $route->setParameter('partner', $partner);

        return $route;
    });

    $rules = [
        'birth_date' => [
            'nullable',
            'date',
            'before_or_equal:today',
            Rule::prohibitedIf(fn () => (function () use ($request) {
                $method = new ReflectionMethod($request, 'birthDateProhibitedUnlessPf');

                return $method->invoke($request);
            })()),
        ],
    ];

    $validator = Validator::make($request->all(), $rules);

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('birth_date'))->toBeTrue();
});

test('instância vazia de UpdatePartnerRequest proibia birth_date indevidamente (regressão)', function () {
    $emptyUpdateRules = (new UpdatePartnerRequest)->baseRules();
    $prohibitedRule = collect($emptyUpdateRules['birth_date'])
        ->first(fn ($rule) => $rule instanceof ProhibitedIf);

    expect($prohibitedRule)->not->toBeNull();

    $validator = Validator::make(
        ['birth_date' => '1988-12-01', 'type' => 'pf'],
        ['birth_date' => $emptyUpdateRules['birth_date']],
    );

    // Closure amarrado ao UpdatePartnerRequest vazio → tipo null → proibido.
    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('birth_date'))->toBeTrue();
});
