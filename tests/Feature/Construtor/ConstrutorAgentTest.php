<?php

use App\Construtor\Agents\ConstrutorAgent;
use App\Construtor\Runtime\AgentRun;
use App\Construtor\Runtime\AgentRunCancelled;
use App\Construtor\Runtime\PageDraft;
use App\Construtor\Runtime\PageVerifier;
use App\Construtor\Runtime\PreviewErrorStore;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorMessage;
use App\Models\ConstrutorPage;
use App\Models\ConstrutorPageFile;
use App\Models\ConstrutorSchemaTable;
use App\Models\User;
use App\Services\Construtor\ConstrutorAgentRunner;
use App\Services\Construtor\ConstrutorPreviewService;
use App\Services\Construtor\ConstrutorStudioService;
use App\Services\Construtor\ConstrutorVersionService;
use Database\Seeders\DatabaseSeeder;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['construtor.agent.queue' => 'sync']);
    actingAsTenantUser();
});

function agentCall(string $tool, array $arguments = []): ToolCall
{
    return new ToolCall('call_'.uniqid(), $tool, $arguments);
}

function codegenPage(array $files = []): ConstrutorPage
{
    $page = app(ConstrutorStudioService::class)->createPage(auth()->user(), 'Painel de teste');
    $page->update(['render_mode' => ConstrutorRenderMode::Codegen]);

    foreach ($files as $path => $content) {
        ConstrutorPageFile::query()->create([
            'page_id' => $page->id,
            'path' => "pages/{$page->id}/{$path}",
            'content' => $content,
            'hash' => ConstrutorPageFile::hashContent($content),
        ]);
    }

    return $page->fresh();
}

function sendToStudio(ConstrutorPage $page, string $message, array $options = []): array
{
    return app(ConstrutorStudioService::class)->processMessage($page, auth()->user(), $message, null, $options);
}

function lastAssistant(): ConstrutorMessage
{
    return ConstrutorMessage::query()->where('role', 'assistant')->latest('created_at')->firstOrFail();
}

function pageSource(ConstrutorPage $page): string
{
    return (string) $page->files()->where('path', 'like', '%Page.tsx')->value('content');
}

const SIMPLE_PAGE = <<<'TSX'
import { Metric } from '@/Components';

export default function Painel() {
    return (
        <div className="space-y-6">
            <Metric label="Total" value={10} />
        </div>
    );
}
TSX;

test('tela nova vira plano estruturado para aprovação, sem gravar arquivos', function () {
    ConstrutorAgent::fake([
        agentCall('ProposePlanTool', [
            'title' => 'Painel financeiro',
            'summary' => 'Acompanhar pagar e receber.',
            'sections' => [
                ['type' => 'kpis', 'title' => 'Indicadores', 'items' => ['A receber', 'A pagar']],
                ['type' => 'form', 'title' => 'Novo título', 'items' => ['Descrição', 'Valor', 'Vencimento']],
            ],
        ]),
        'Preparei o plano com indicadores e o formulário de novo título. Posso montar?',
    ]);

    $page = codegenPage();
    $result = sendToStudio($page, 'Quero um painel financeiro com indicadores e cadastro em modal');

    expect($result['mode'])->toBe('plan')
        ->and($result['awaitingConfirmation'])->toBeTrue()
        ->and($result['plan']['sections'][1]['items'])->toBe(['Descrição', 'Valor', 'Vencimento'])
        ->and($page->files()->count())->toBe(0)
        ->and(lastAssistant()->metadata['plan']['title'])->toBe('Painel financeiro');
});

test('modo plano não deixa o agente editar arquivos', function () {
    ConstrutorAgent::fake([
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        'Ok.',
    ]);

    $page = codegenPage();
    sendToStudio($page, 'Faça uma tela');

    expect($page->files()->count())->toBe(0);
});

test('aprovar o plano constrói a tela, verifica e cria uma versão', function () {
    ConstrutorAgent::fake([
        agentCall('ProposePlanTool', ['title' => 'Painel', 'summary' => 'Resumo', 'sections' => [['type' => 'kpis', 'title' => 'Total']]]),
        'Plano pronto. Posso montar?',
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        agentCall('CheckPageTool'),
        agentCall('SuggestNextStepsTool', ['suggestions' => ['Adicionar filtro por período']]),
        'Montei o painel com o indicador de total.',
    ]);

    $page = codegenPage();
    sendToStudio($page, 'Quero um painel');
    $result = sendToStudio($page, 'Pode montar a tela.', ['action' => 'build']);

    expect($result['applied'])->toBeTrue()
        ->and($result['assistantMessage'])->toBe('Montei o painel com o indicador de total.')
        ->and($result['suggestions'])->toBe(['Adicionar filtro por período'])
        ->and(pageSource($page))->toContain('<Metric label="Total"')
        ->and($page->versions()->count())->toBe(1)
        ->and($result['diff'][0])->toMatchArray(['path' => 'Page.tsx', 'status' => 'added']);
});

test('aprovação em texto passa do plano para a construção', function () {
    ConstrutorAgent::fake([
        agentCall('ProposePlanTool', ['title' => 'Painel', 'summary' => 'Resumo', 'sections' => [['type' => 'kpis', 'title' => 'Total']]]),
        'Posso montar?',
        agentCall('StartBuildTool'),
        '',
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        'Pronto, montei.',
    ]);

    $page = codegenPage();
    sendToStudio($page, 'Quero um painel');
    $result = sendToStudio($page, 'ok, manda ver');

    expect($result['applied'])->toBeTrue()
        ->and(pageSource($page))->toContain('export default function Painel');
});

test('ajuste numa tela existente edita só as linhas pedidas e responde o que mudou', function () {
    $source = <<<'TSX'
import { TextInput } from '@/Components';

export default function Cadastro() {
    return (
        <div className="space-y-4">
            <TextInput value="" onChange={() => {}} />
        </div>
    );
}
TSX;

    ConstrutorAgent::fake([
        agentCall('ViewFileTool', ['path' => 'Page.tsx']),
        agentCall('LineReplaceTool', [
            'path' => 'Page.tsx',
            'search' => '<TextInput value="" onChange={() => {}} />',
            'first_line' => 6,
            'last_line' => 6,
            'replace' => '            <TextInput label="Descrição" value="" onChange={() => {}} />',
        ]),
        agentCall('CheckPageTool'),
        'Coloquei o rótulo "Descrição" no campo do formulário.',
    ]);

    $page = codegenPage(['Page.tsx' => $source]);
    $result = sendToStudio($page, 'os campos da modal não tem label para identificar cada campo');

    expect($result['applied'])->toBeTrue()
        ->and($result['assistantMessage'])->toBe('Coloquei o rótulo "Descrição" no campo do formulário.')
        ->and(pageSource($page))->toContain('<TextInput label="Descrição"')
        ->and(pageSource($page))->toContain('export default function Cadastro');
});

test('código reprovado volta para o agente corrigir sozinho antes de responder', function () {
    ConstrutorAgent::fake([
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => "export default function X() { fetch('/x'); return null; }"]),
        'Atualizei.',
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        agentCall('CheckPageTool'),
        'Troquei a busca externa pelo indicador com dados do ERP.',
    ]);

    $page = codegenPage(['Page.tsx' => "export default function A() { return null; }\n"]);
    $result = sendToStudio($page, 'busque dados de outro lugar');

    expect($result['applied'])->toBeTrue()
        ->and($result['assistantMessage'])->toBe('Troquei a busca externa pelo indicador com dados do ERP.')
        ->and(pageSource($page))->toBe(SIMPLE_PAGE);
});

test('se o agente não consegue corrigir, a tela continua como estava', function () {
    $invalid = "export default function X() { fetch('/x'); return null; }";

    ConstrutorAgent::fake([
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => $invalid]),
        'Atualizei.',
        'Tentei.',
        'Tentei de novo.',
    ]);

    $page = codegenPage(['Page.tsx' => SIMPLE_PAGE]);
    $result = sendToStudio($page, 'busque dados de outro lugar');

    expect($result['applied'])->toBeFalse()
        ->and($result['errors'])->not->toBeEmpty()
        ->and(pageSource($page))->toBe(SIMPLE_PAGE)
        ->and($page->versions()->count())->toBe(0);
});

test('rascunho recusa caminhos fora da tela e acha o trecho quando as linhas mudaram', function () {
    $draft = new PageDraft('p1', ['pages/p1/Page.tsx' => "a\nb\nc\nd"]);

    expect(fn () => $draft->write('../../.env', 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $draft->write('Page.php', 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $draft->replaceLines('Page.tsx', 'zzz', 1, 1, 'y'))->toThrow(InvalidArgumentException::class);

    $draft->replaceLines('Page.tsx', 'c', 1, 1, 'C');

    expect($draft->read('Page.tsx'))->toBe("a\nb\nC\nd")
        ->and($draft->storedFiles())->toHaveKey('pages/p1/Page.tsx')
        ->and($draft->changedPaths())->toBe(['Page.tsx']);
});

test('pedido de cancelamento interrompe o próximo passo do agente', function () {
    $page = codegenPage();
    $run = new AgentRun('r1', $page, auth()->user(), new PageDraft($page->id), AgentRun::MODE_BUILD);

    AgentRun::requestCancel($page->id, 'r1');

    expect(fn () => $run->step('ViewFileTool', 'Lendo'))->toThrow(AgentRunCancelled::class);
});

test('erros do preview ficam disponíveis para o agente e a versão mostra os arquivos', function () {
    ConstrutorAgent::fake([
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        'Pronto.',
    ]);

    $page = codegenPage(['Page.tsx' => "export default function A() { return null; }\n"]);

    $this->postJson(route('construtor.studio.preview-errors', $page), ['kind' => 'runtime', 'message' => 'Cannot read properties of undefined'])->assertOk();

    expect(PreviewErrorStore::recent($page->id)[0]['message'])->toBe('Cannot read properties of undefined');

    sendToStudio($page, 'corrija o erro');
    $version = $page->versions()->firstOrFail();

    $files = $this->getJson(route('construtor.studio.version-files', [$page, $version->id]))
        ->assertOk()
        ->json('files');

    expect($files['Page.tsx'])->toBe(SIMPLE_PAGE);

    expect(PreviewErrorStore::recent($page->id))->toBe([]);
});

test('chat do estúdio devolve o resultado do agente no formato novo', function () {
    ConstrutorAgent::fake([
        agentCall('ProposePlanTool', ['title' => 'Painel', 'summary' => 'Resumo', 'sections' => [['type' => 'table', 'title' => 'Lista', 'items' => ['Nome']]]]),
        'Posso montar?',
    ]);

    $page = codegenPage();

    $this->postJson(route('construtor.studio.chat', $page), ['message' => 'Quero uma lista'])
        ->assertOk()
        ->assertJsonPath('mode', 'plan')
        ->assertJsonPath('awaitingConfirmation', true)
        ->assertJsonPath('plan.sections.0.type', 'table')
        ->assertJsonPath('assistantMessage', 'Posso montar?');
});

test('verificação aponta campos sem rótulo como aviso', function () {
    $page = codegenPage();
    $run = new AgentRun('r2', $page, User::query()->firstOrFail(), new PageDraft($page->id, [
        "pages/{$page->id}/Page.tsx" => "import { TextInput } from '@/Components';\n\nexport default function A() {\n    return <div><TextInput value=\"\" onChange={() => {}} /></div>;\n}\n",
    ]), AgentRun::MODE_BUILD);

    $result = app(PageVerifier::class)->verify($run);

    expect($result['valid'])->toBeTrue()
        ->and($result['warnings'][0] ?? '')->toContain('sem rótulo visível');
});

test('tela existente aceita plano para reformulação grande sem editar nada', function () {
    ConstrutorAgent::fake([
        agentCall('ProposePlanTool', ['title' => 'Painel novo', 'summary' => 'Reformulação', 'sections' => [['type' => 'kpis', 'title' => 'Indicadores', 'items' => ['Total']]]]),
        'Antes de refazer, veja o plano. Posso montar?',
    ]);

    $page = codegenPage(['Page.tsx' => SIMPLE_PAGE]);
    $result = sendToStudio($page, 'refaça a tela inteira com outro layout');

    expect($result['mode'])->toBe('plan')
        ->and($result['awaitingConfirmation'])->toBeTrue()
        ->and($result['applied'])->toBeFalse()
        ->and(pageSource($page))->toBe(SIMPLE_PAGE)
        ->and($page->versions()->count())->toBe(0);
});

test('a tela fica ocupada durante um turno e libera ao terminar', function () {
    ConstrutorAgent::fake(['Tudo certo.']);

    $page = codegenPage(['Page.tsx' => SIMPLE_PAGE]);
    Cache::put('construtor:agent-busy:'.tenant('id').':'.$page->id, 'outro-turno', 60);

    $this->postJson(route('construtor.studio.chat', $page), ['message' => 'mude o título'])
        ->assertStatus(409)
        ->assertJsonPath('assistantMessage', fn (string $text) => str_contains($text, 'pedido anterior'));

    $this->postJson(route('construtor.studio.restore', $page), ['version_id' => (string) Str::uuid()])->assertStatus(409);

    Cache::forget('construtor:agent-busy:'.tenant('id').':'.$page->id);
    sendToStudio($page, 'mude o título');

    expect(ConstrutorAgentRunner::busy($page->id))->toBeFalse();
});

test('status do turno devolve a resposta quando o broadcast não chega', function () {
    ConstrutorAgent::fake(['Pronto.']);

    $page = codegenPage(['Page.tsx' => SIMPLE_PAGE]);
    $result = sendToStudio($page, 'confira a tela');

    $this->getJson(route('construtor.studio.run-status', [$page, $result['run_id']]))
        ->assertOk()
        ->assertJsonPath('done', true)
        ->assertJsonPath('message.content', 'Pronto.');

    $this->getJson(route('construtor.studio.run-status', [$page, 'desconhecido']))
        ->assertOk()
        ->assertJsonPath('done', false);
});

test('restaurar versão limpa os erros do preview', function () {
    ConstrutorAgent::fake([
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        'Pronto.',
    ]);

    $page = codegenPage(['Page.tsx' => "export default function A() { return null; }\n"]);
    sendToStudio($page, 'mostre o total');
    PreviewErrorStore::push($page->id, ['kind' => 'runtime', 'message' => 'quebrou']);

    $this->postJson(route('construtor.studio.restore', $page), ['version_id' => $page->versions()->firstOrFail()->id])->assertOk();

    expect(PreviewErrorStore::recent($page->id))->toBe([]);
});

test('tela publicada continua com a versão publicada enquanto o estúdio edita', function () {
    $published = "export default function Publicada() { return null; }\n";
    $page = codegenPage(['Page.tsx' => $published]);
    $version = app(ConstrutorVersionService::class)->save($page, auth()->user(), 'Publicação');
    $page->update(['status' => 'published', 'published_version_id' => $version->id]);

    ConstrutorAgent::fake([
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => SIMPLE_PAGE]),
        'Pronto.',
    ]);
    sendToStudio($page, 'mostre o total');

    $map = app(ConstrutorPreviewService::class)->publishedFilesMap($page->fresh());

    expect(pageSource($page))->toBe(SIMPLE_PAGE)
        ->and(array_values($map))->toHaveCount(1)
        ->and(array_values($map)[0])->toContain('Publicada');

    $this->get(route('construtor.pages.show', $page->slug))
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia
            ->where('page.published', true)
            ->where('page.files.0.hash', ConstrutorPageFile::hashContent($published)));
});

test('tabelas ext só são criadas quando a tela passa na verificação', function () {
    $slug = 'notas_'.Str::lower(Str::random(6));
    $operation = ['action' => 'create_table', 'slug' => $slug, 'label' => 'Notas', 'columns' => [['name' => 'texto', 'type' => 'string', 'nullable' => false]]];
    $page = codegenPage(['Page.tsx' => SIMPLE_PAGE]);

    ConstrutorAgent::fake([
        agentCall('ManageExtTableTool', ['action' => 'apply', 'operations' => [$operation]]),
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => "export default function X() { fetch('/x'); return null; }"]),
        'Atualizei.',
        'Tentei.',
        'Tentei de novo.',
    ]);
    $failed = sendToStudio($page, 'guarde anotações');

    expect($failed['applied'])->toBeFalse()
        ->and(ConstrutorSchemaTable::query()->where('slug', $slug)->exists())->toBeFalse();

    $code = "import { requestApi } from '@/utils/apiV1Client';\n\nexport default function Notas() {\n    requestApi({ method: 'GET', path: '/api/v1/ext/{$slug}' });\n    return null;\n}\n";

    ConstrutorAgent::fake([
        agentCall('ManageExtTableTool', ['action' => 'apply', 'operations' => [$operation]]),
        agentCall('WriteFileTool', ['path' => 'Page.tsx', 'content' => $code]),
        'Criei as anotações.',
    ]);
    $applied = sendToStudio($page->fresh(), 'guarde anotações');

    expect($applied['applied'])->toBeTrue()
        ->and(ConstrutorSchemaTable::query()->where('slug', $slug)->exists())->toBeTrue();
});

test('turno recomeça uma vez quando a OpenAI perde a resposta anterior', function () {
    $calls = 0;
    ConstrutorAgent::fake(function () use (&$calls) {
        if ($calls++ === 0) {
            throw new RequestException(new Response(new Psr7Response(400, [], '{"error":{"code":"previous_response_not_found"}}')));
        }

        return 'Ajuste aplicado.';
    });

    $result = sendToStudio(codegenPage(['Page.tsx' => SIMPLE_PAGE]), 'Troque o título');

    expect($calls)->toBe(2)
        ->and($result['assistantMessage'])->toBe('Ajuste aplicado.');
});
