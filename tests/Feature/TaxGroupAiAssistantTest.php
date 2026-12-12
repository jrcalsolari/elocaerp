<?php

use App\Ai\Agents\TaxGroupCopilotAgent;
use App\Ai\Catalog\TaxGroupAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\TaxGroupPayloadValidator;
use App\Ai\Tools\TaxGroups\CreateTaxGroupTool;
use App\Ai\Tools\TaxGroups\GetTaxGroupSchemaTool;
use App\Ai\Tools\TaxGroups\QueryTaxGroupsTool;
use App\Models\TaxGroup;
use App\Services\Ai\AiPendingApprovalService;
use App\Services\Fiscal\TaxGroupRulesService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de tributações usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'fiscal.tax-groups.index']);

    expect($context->contextKey())->toBe('tax_groups')
        ->and($context->isTaxGroupContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('tax-groups');
});

test('GetTaxGroupSchemaTool devolve catálogo', function () {
    $tool = new GetTaxGroupSchemaTool(app(TaxGroupAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('tax_groups')
        ->and($payload['modelo']['campos_essenciais'])->toHaveKey('name');
});

test('CreateTaxGroupTool persiste grupo com regra ICMS', function () {
    $name = 'Tributação IA '.substr(uniqid(), -6);

    $tool = new CreateTaxGroupTool(
        app(TaxGroupPayloadValidator::class),
        app(TaxGroupRulesService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => $name,
            'active' => true,
            'icms' => ['cst' => '00', 'rate_percent' => 18],
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(TaxGroup::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryTaxGroupsTool lista tributações', function () {
    TaxGroup::query()->firstOrCreate(['name' => 'Grupo IA Query'], ['active' => true]);

    $tool = new QueryTaxGroupsTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});

test('card de aprovação de regras tributárias mostra grupo mesmo sem payload', function () {
    $group = TaxGroup::query()->firstOrCreate(['name' => 'Grupo card IA'], ['active' => true]);

    $pending = app(AiPendingApprovalService::class)->enrichPendingApprovals([
        [
            'tool' => 'update_tax_group_rules',
            'arguments' => [
                'tax_group_id' => $group->id,
                'payload' => [],
            ],
        ],
    ], null);

    expect($pending[0]['preview'] ?? [])->not->toBeEmpty()
        ->and(collect($pending[0]['preview'])->pluck('label'))->toContain('Grupo tributário');
});

test('preview de aprovação de regras IBS/CBS mostra antes e depois', function () {
    $group = TaxGroup::query()->firstOrCreate(['name' => 'Grupo preview IA'], ['active' => true]);
    $group->ibsCbsRule()->updateOrCreate(
        ['tax_group_id' => $group->id],
        ['cst_code' => '000', 'class_trib_code' => '000001', 'cbs_rate' => 0.1, 'ibs_state_rate' => 0.1],
    );

    $rows = app(TaxGroupPayloadValidator::class)->previewRulesApproval([
        'ibs_cbs' => [
            'cst_code' => '000',
            'class_trib_code' => '000001',
            'cbs_rate' => 0.9,
            'ibs_state_rate' => 0.1,
        ],
    ], $group->id);

    $labels = collect($rows)->pluck('label')->all();
    $cbsRow = collect($rows)->firstWhere('label', 'Alíquota CBS');

    expect($labels)->toContain('Grupo tributário', 'Alíquota CBS', 'CST IBS/CBS')
        ->and($cbsRow['value'] ?? '')->toContain('→');
});

test('instruções do agente de tributações mencionam schema', function () {
    $text = (string) (new TaxGroupCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'fiscal.tax-groups.index']),
    ))->instructions();

    expect($text)->toContain('GetTaxGroupSchemaTool')
        ->and($text)->toContain('RN-IA-02');
});
