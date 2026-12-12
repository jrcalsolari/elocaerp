<?php

use App\Ai\Catalog\PartnerAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\GetPartnerSchemaTool;
use App\Enums\PartnerRoleKind;
use App\Enums\PartnerType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('get partner schema tool section database retorna database_graph', function () {
    $context = new AiAssistantContext(
        route: 'partners.index',
        partnerRole: PartnerRoleKind::Client,
        search: '',
        tql: '',
        context: [],
    );

    $tool = new GetPartnerSchemaTool($context, app(PartnerAgentSchema::class));
    $response = json_decode((string) $tool->handle(new Request([
        'section' => 'database',
    ])), true);

    expect($response['section'])->toBe('database')
        ->and($response['schema'])->toHaveKey('database_graph')
        ->and($response['schema']['database_graph']['tables'])->toHaveKey('partners');
});

test('partner agent schema all inclui database_graph', function () {
    $schema = app(PartnerAgentSchema::class)->build(PartnerRoleKind::Client);

    expect($schema)->toHaveKey('database_graph')
        ->and($schema['database_graph']['domain'])->toBe('partners');
});

test('schema enum comment command gera texto parseavel', function () {
    Artisan::call('schema:enum-comment', [
        'enum' => PartnerType::class,
        'purpose' => 'Tipo de pessoa',
    ]);

    $output = Artisan::output();

    expect($output)->toContain('Enum: pf=Pessoa física')
        ->and($output)->toContain('Ref: App\\Enums\\PartnerType');
});

test('schema check comments passa em ambiente de testes', function () {
    $exitCode = Artisan::call('schema:check-comments', ['--tenant' => 'demo']);

    expect($exitCode)->toBe(0);
});
