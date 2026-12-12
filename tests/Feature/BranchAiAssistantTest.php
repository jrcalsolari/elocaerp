<?php

use App\Ai\Agents\BranchCopilotAgent;
use App\Ai\Catalog\BranchAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\BranchPayloadValidator;
use App\Ai\Tools\Branches\CreateBranchTool;
use App\Ai\Tools\Branches\DeleteBranchTool;
use App\Ai\Tools\Branches\GetBranchSchemaTool;
use App\Ai\Tools\Branches\LookupBranchesTool;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Models\Branch;
use App\Services\Organization\BranchService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de filiais usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'branches.index']);

    expect($context->contextKey())->toBe('branches')
        ->and($context->isBranchContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('branches');
});

test('ListScreenAgentsTool inclui agente de filiais', function () {
    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect(collect($payload['agents'])->pluck('key'))->toContain('branches', 'warehouses');
});

test('GetBranchSchemaTool devolve catálogo operacional', function () {
    $tool = new GetBranchSchemaTool(app(BranchAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKeys(['domain', 'modelo', 'tools'])
        ->and($payload['domain'])->toBe('branches');
});

test('LookupBranchesTool encontra filial por nome', function () {
    $branch = Branch::query()->first();

    expect($branch)->not->toBeNull();

    $tool = new LookupBranchesTool;
    $payload = json_decode((string) $tool->handle(new Request(['search' => $branch->name])), true);

    expect($payload['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['branches'])->pluck('id'))->toContain($branch->id);
});

test('CreateBranchTool persiste filial válida', function () {
    $tool = new CreateBranchTool(
        app(BranchPayloadValidator::class),
        app(BranchService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => 'Filial IA Teste',
            'trade_name' => 'IA Teste',
            'active' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and($payload['ui_actions'] ?? [])->not->toBeEmpty()
        ->and(Branch::query()->find($payload['branch_id']))->not->toBeNull();
});

test('CreateBranchTool recusa CNPJ duplicado', function () {
    $existing = Branch::query()->whereNotNull('document_digits')->first();

    if (! $existing) {
        $existing = Branch::query()->create([
            'name' => 'Filial CNPJ Base',
            'document' => '27.941.003/0001-86',
            'active' => true,
        ]);
    }

    $tool = new CreateBranchTool(
        app(BranchPayloadValidator::class),
        app(BranchService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => 'Outra Filial',
            'document' => $existing->document,
        ],
    ])), true);

    expect($payload['error'] ?? null)->toContain('CNPJ')
        ->and($payload['existing_branch_id'] ?? null)->toBe($existing->id);
});

test('DeleteBranchTool bloqueia exclusão da matriz', function () {
    $main = Branch::query()->where('is_main', true)->first()
        ?? Branch::query()->first();

    if ($main && ! $main->is_main) {
        Branch::query()->update(['is_main' => false]);
        $main->update(['is_main' => true]);
    }

    expect($main)->not->toBeNull();

    $tool = new DeleteBranchTool(AiAssistantContext::fromArray(['route' => 'branches.index']));
    $payload = json_decode((string) $tool->handle(new Request(['branch_id' => $main->id])), true);

    expect($payload['error'] ?? null)->toContain('matriz');
});

test('instruções do agente de filiais mencionam schema e confirmação', function () {
    $text = (string) (new BranchCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'branches.index']),
    ))->instructions();

    expect($text)->toContain('GetBranchSchemaTool')
        ->and($text)->toContain('RN-IA-02');
});
