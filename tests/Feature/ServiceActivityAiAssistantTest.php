<?php

use App\Ai\Agents\ServiceActivityCopilotAgent;
use App\Ai\Catalog\ServiceActivityAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ServiceActivityPayloadValidator;
use App\Ai\Tools\ServiceActivities\CreateServiceActivityTool;
use App\Ai\Tools\ServiceActivities\GetServiceActivitySchemaTool;
use App\Ai\Tools\ServiceActivities\LookupServiceActivitiesTool;
use App\Models\ServiceActivity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de atividades usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'fiscal.service-activities.index']);

    expect($context->contextKey())->toBe('service_activities')
        ->and($context->isServiceActivityContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('service-activities');
});

test('GetServiceActivitySchemaTool devolve catálogo', function () {
    $tool = new GetServiceActivitySchemaTool(app(ServiceActivityAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('service_activities')
        ->and($payload['modelo']['campos_essenciais'])->toHaveKey('description');
});

test('CreateServiceActivityTool persiste atividade válida', function () {
    $code = 'IA'.substr(uniqid(), -4);

    $tool = new CreateServiceActivityTool(app(ServiceActivityPayloadValidator::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'service_code' => $code,
            'description' => 'Atividade IA Teste',
            'iss_rate' => 5,
            'active' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(ServiceActivity::query()->where('service_code', $code)->exists())->toBeTrue();
});

test('CreateServiceActivityTool bloqueia código duplicado', function () {
    $existing = ServiceActivity::query()->first();

    expect($existing)->not->toBeNull();

    $tool = new CreateServiceActivityTool(app(ServiceActivityPayloadValidator::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'service_code' => $existing->service_code,
            'description' => 'Duplicata IA',
        ],
    ])), true);

    expect($payload)->toHaveKey('error')
        ->and($payload['existing_service_activity_id'] ?? null)->toBe($existing->id);
});

test('LookupServiceActivitiesTool encontra por descrição', function () {
    $activity = ServiceActivity::query()->first();

    expect($activity)->not->toBeNull();

    $tool = new LookupServiceActivitiesTool;
    $payload = json_decode((string) $tool->handle(new Request(['search' => $activity->description])), true);

    expect($payload['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['activities'])->pluck('id'))->toContain($activity->id);
});

test('CreateServiceActivityTool exige permissão fiscal', function () {
    $user = User::factory()->create();
    $user->syncRoles(['operator']);
    actingAs($user);

    $tool = new CreateServiceActivityTool(app(ServiceActivityPayloadValidator::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'description' => 'Sem permissão',
        ],
    ])), true);

    expect($payload['error'] ?? '')->toContain('fiscal.service_activities.create');
});

test('instruções do agente de atividades mencionam schema', function () {
    $text = (string) (new ServiceActivityCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'fiscal.service-activities.index']),
    ))->instructions();

    expect($text)->toContain('GetServiceActivitySchemaTool')
        ->and($text)->toContain('RN-IA-02');
});
