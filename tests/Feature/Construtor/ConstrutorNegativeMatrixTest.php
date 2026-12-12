<?php

/**
 * Onda 6 (T58–T62): negativos determinísticos — sem template, SecurityGate, openUrl seguro.
 */

use App\Construtor\Codegen\CodegenStudioService;
use App\Construtor\Codegen\SecurityGate;
use App\Models\ConstrutorPage;
use App\Models\User;

beforeEach(function () {
    config(['construtor.default_render_mode' => 'codegen', 'ai.providers.openai.key' => null]);
    $this->admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    actingAsTenantUser($this->admin);
    $this->service = app(CodegenStudioService::class);
});

it('T58 security gate blocks eval and external fetch patterns', function () {
    $gate = app(SecurityGate::class);

    expect($gate->validate(['pages/x/Page.tsx' => "eval('alert(1)')"])['valid'])->toBeFalse()
        ->and($gate->validate(['pages/x/Page.tsx' => "fetch('https://evil.com/x')"])['valid'])->toBeFalse();
});

afterEach(function () {
    withTenant(function () {
        ConstrutorPage::query()
            ->where('slug', 'like', 'neg-%')
            ->each(fn (ConstrutorPage $page) => $page->delete());
    });
});
