<?php

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Entity\CreateEntityRecordTool;
use App\Ai\Tools\Entity\DeleteEntityRecordTool;
use App\Ai\Tools\Entity\QueryEntityTool;
use App\Ai\Tools\Entity\UpdateEntityRecordTool;
use App\Enums\TicketPriority;
use App\Models\FieldActivityType;
use App\Models\FieldTeam;
use App\Models\SlaPolicy;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function fieldSpecTool(string $toolClass, string $key): object
{
    $spec = app(EntitySpecCatalog::class)->get($key);

    return new $toolClass($spec, AiAssistantContext::fromArray(['route' => $spec->route]));
}

function runFieldSpecTool(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true);
}

/**
 * @return array<string, array{first_response_minutes: int, resolution_minutes: int}>
 */
function slaTargets(int $first, int $resolution): array
{
    return collect(TicketPriority::cases())
        ->mapWithKeys(fn (TicketPriority $priority) => [$priority->value => ['first_response_minutes' => $first, 'resolution_minutes' => $resolution]])
        ->all();
}

test('telas de campo e de SLA usam o copiloto genérico', function (string $route, string $key) {
    expect(AiAssistantContext::fromArray(['route' => $route])->screenAgentKey())->toBe($key);
})->with([
    ['field.activity-types.index', 'field-activity-types'],
    ['field.skills.index', 'field-skills'],
    ['field.teams.index', 'field-teams'],
    ['field.recurrences.index', 'field-recurrences'],
    ['settings.sla-policies.index', 'sla-policies'],
]);

test('consulta de tipos de atividade ignora os arquivados, como a listagem', function () {
    FieldActivityType::query()->create(['name' => 'Tipo Ativo Copiloto', 'color' => '#112233', 'default_duration_minutes' => 60]);
    FieldActivityType::query()->create(['name' => 'Tipo Arquivado Copiloto', 'color' => '#112233', 'default_duration_minutes' => 60, 'archived_at' => now()]);

    $names = collect(runFieldSpecTool(fieldSpecTool(QueryEntityTool::class, 'field-activity-types'), ['search' => 'Copiloto'])['rows'])->pluck('name');

    expect($names->all())->toBe(['Tipo Ativo Copiloto']);
});

test('tipo de atividade valida cor e duração com o formulário da tela', function () {
    $invalid = runFieldSpecTool(fieldSpecTool(CreateEntityRecordTool::class, 'field-activity-types'), [
        'payload' => ['name' => 'Sem cor', 'color' => 'azul', 'default_duration_minutes' => 5],
    ]);

    expect($invalid['details'])->toHaveKeys(['color', 'default_duration_minutes'])
        ->and(FieldActivityType::query()->where('name', 'Sem cor')->exists())->toBeFalse();
});

test('renomear equipe preserva os técnicos vinculados', function () {
    $team = FieldTeam::query()->create(['name' => 'Equipe Antiga']);
    $technicianIds = $team->technicians()->getRelated()->newQuery()->limit(1)->pluck('id')->all();
    $team->technicians()->sync($technicianIds);

    $result = runFieldSpecTool(fieldSpecTool(UpdateEntityRecordTool::class, 'field-teams'), [
        'id' => $team->id,
        'payload' => ['name' => 'Equipe Nova'],
    ]);

    expect($result['success'] ?? false)->toBeTrue()
        ->and($team->fresh()->name)->toBe('Equipe Nova')
        ->and($team->technicians()->pluck('field_technicians.id')->all())->toBe($technicianIds);
});

test('nova política de SLA padrão desmarca a anterior e rejeita resolução menor que a 1ª resposta', function () {
    $previous = SlaPolicy::query()->create(['name' => 'Padrão anterior', 'is_default' => true, 'targets' => slaTargets(30, 240)]);
    $tool = fieldSpecTool(CreateEntityRecordTool::class, 'sla-policies');

    $invalid = runFieldSpecTool($tool, ['payload' => ['name' => 'Inválida', 'targets' => slaTargets(120, 60)]]);
    $created = runFieldSpecTool($tool, ['payload' => ['name' => 'Contrato Ouro', 'is_default' => true, 'targets' => slaTargets(15, 120)]]);

    expect($invalid)->toHaveKey('details')
        ->and($created['success'] ?? false)->toBeTrue()
        ->and(SlaPolicy::query()->where('name', 'Contrato Ouro')->value('is_default'))->toBeTrue()
        ->and($previous->fresh()->is_default)->toBeFalse();
});

test('política de SLA padrão não pode ser excluída pelo copiloto', function () {
    SlaPolicy::query()->update(['is_default' => false]);
    $policy = SlaPolicy::query()->create(['name' => 'Padrão protegida', 'is_default' => true, 'targets' => slaTargets(30, 240)]);

    $result = runFieldSpecTool(fieldSpecTool(DeleteEntityRecordTool::class, 'sla-policies'), ['id' => $policy->id]);

    expect($result)->toHaveKey('error')
        ->and(SlaPolicy::query()->whereKey($policy->id)->exists())->toBeTrue();
});
