<?php

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\Activation\GetActivationProjectSnapshotTool;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Services\Activation\ActivationProjectAdvisorService;
use App\Services\Activation\ActivationProjectInsightsService;
use App\Services\Activation\ActivationProjectService;
use App\Services\Activation\ActivationReadinessService;
use App\Support\Activation\ActivationProductName;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto do ativador usa chave e agente isolados', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'platform.activation.index',
        'activation_project_id' => '11111111-1111-1111-1111-111111111111',
    ]);

    expect($context->contextKey())->toBe('activation.11111111-1111-1111-1111-111111111111')
        ->and($context->isActivationContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('activation')
        ->and($context->activationProjectId())->toBe('11111111-1111-1111-1111-111111111111');

    $fiscalContext = AiAssistantContext::fromArray([
        'route' => 'platform.activation.index',
        'delegated_agent' => 'activation.fiscal',
        'activation_project_id' => '11111111-1111-1111-1111-111111111111',
    ]);

    expect($fiscalContext->screenAgentKey())->toBe('activation.fiscal')
        ->and($fiscalContext->contextKey())->toBe('activation.fiscal.11111111-1111-1111-1111-111111111111');
});

test('registro de agentes inclui ativador', function () {
    $registry = app(ScreenAgentRegistry::class);

    $definition = $registry->get('activation');
    $fiscal = $registry->get('activation.fiscal');

    expect($definition->key())->toBe('activation')
        ->and($definition->label())->toBe(ActivationProductName::DISPLAY_NAME)
        ->and((string) $definition->description())->toContain('diagnóstico')
        ->and($fiscal->key())->toBe('activation.fiscal');

    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    $activation = collect($payload['agents'])->firstWhere('key', 'activation');

    expect($activation)->not->toBeNull()
        ->and($activation['label'] ?? null)->toBe(ActivationProductName::DISPLAY_NAME);
});

test('GetActivationProjectSnapshotTool devolve snapshot do projeto', function () {
    withTenant(function () {
        $project = app(ActivationProjectService::class)->create(['name' => 'Copilot'], auth()->id());

        $context = AiAssistantContext::fromArray([
            'route' => 'platform.activation.index',
            'activation_project_id' => $project->id,
        ]);

        $tool = new GetActivationProjectSnapshotTool(
            $context,
            app(ActivationProjectInsightsService::class),
            app(ActivationReadinessService::class),
            app(ActivationProjectAdvisorService::class),
        );

        $payload = json_decode((string) $tool->handle(new Request([])), true);

        expect($payload['activation_project_id'] ?? null)->toBe($project->id)
            ->and($payload['project']['name'] ?? null)->toBe('Copilot')
            ->and($payload)->toHaveKeys(['insights', 'readiness', 'advisor', 'mvp_scope']);
    });
});
