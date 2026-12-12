<?php

use App\Ai\Agents\PartnerCopilotAgent;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\LookupPartnersTool;
use App\Construtor\Codegen\CompileGate;
use App\Construtor\Codegen\ConstrutorCompileClient;
use App\Construtor\Codegen\PageFileSyncService;
use App\Jobs\Ai\ProcessAiChatTurnJob;
use App\Models\AiConversation;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Ai\AiChatService;
use App\Services\Construtor\ConstrutorPreviewService;
use App\Support\Runtime\LambdaRuntime;
use FlareIA\Sdk\Laravel\Senders\LaravelBrefSender;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

afterEach(function () {
    putenv('LAMBDA_TASK_ROOT');
    unset($_ENV['LAMBDA_TASK_ROOT'], $_SERVER['LAMBDA_TASK_ROOT']);
});

test('config é serializável para config:cache do Bref no cold start', function () {
    $this->artisan('config:cache')->assertSuccessful();
    $this->artisan('config:clear')->assertSuccessful();
});

test('disco s3 com endpoint vazio não repassa a chave ao cliente', function () {
    config([
        'filesystems.disks.s3.endpoint' => '',
        'filesystems.disks.s3.url' => null,
        'filesystems.disks.s3_temporary.endpoint' => 'http://minio:9000',
    ]);

    $method = new ReflectionMethod(AppServiceProvider::class, 'omitEmptyCloudEndpoints');
    $method->invoke(app()->getProvider(AppServiceProvider::class));

    expect(config('filesystems.disks.s3'))->not->toHaveKey('endpoint')
        ->and(config('filesystems.disks.s3'))->not->toHaveKey('url')
        ->and(config('filesystems.disks.s3_temporary.endpoint'))->toBe('http://minio:9000');
});

test('pusher omit host quando PUSHER_HOST está vazio', function () {
    $previous = getenv('PUSHER_HOST');

    putenv('PUSHER_HOST');
    unset($_ENV['PUSHER_HOST'], $_SERVER['PUSHER_HOST']);

    $broadcasting = require config_path('broadcasting.php');

    expect($broadcasting['connections']['pusher']['options'])
        ->not->toHaveKey('host')
        ->and($broadcasting['connections']['pusher']['options']['cluster'])->toBe('mt1');

    if ($previous !== false) {
        putenv('PUSHER_HOST='.$previous);
        $_ENV['PUSHER_HOST'] = $previous;
    }
});

test('central_domains lê TENANCY_CENTRAL_DOMAINS', function () {
    $previous = getenv('TENANCY_CENTRAL_DOMAINS');

    putenv('TENANCY_CENTRAL_DOMAINS=erp.example.com, app.example.com ');
    $_ENV['TENANCY_CENTRAL_DOMAINS'] = 'erp.example.com, app.example.com ';

    $tenancy = require config_path('tenancy.php');

    expect($tenancy['central_domains'])->toBe(['erp.example.com', 'app.example.com']);

    if ($previous !== false) {
        putenv('TENANCY_CENTRAL_DOMAINS='.$previous);
        $_ENV['TENANCY_CENTRAL_DOMAINS'] = $previous;
    } else {
        putenv('TENANCY_CENTRAL_DOMAINS');
        unset($_ENV['TENANCY_CENTRAL_DOMAINS']);
    }
});

test('fila registra falhas e lotes no banco central', function () {
    expect(config('queue.failed.database'))->toBe('central')
        ->and(config('queue.batching.database'))->toBe('central');
});

test('chat enfileira o turno no lambda em vez de chamar o modelo na web', function () {
    putenv('LAMBDA_TASK_ROOT=/var/task');
    $_ENV['LAMBDA_TASK_ROOT'] = '/var/task';

    Queue::fake();
    actingAsTenantUser();

    PartnerCopilotAgent::fake(['Não deveria rodar na função web.']);

    $response = $this->postJson(route('ai.chat.store'), [
        'message' => 'Olá',
        'context' => ['route' => 'partners.clients.index', 'partner_role' => 'clients'],
    ]);

    $response->assertAccepted()
        ->assertJsonPath('pending', true);

    Queue::assertPushed(ProcessAiChatTurnJob::class, function (ProcessAiChatTurnJob $job): bool {
        return $job->turn === 'message' && $job->message === 'Olá';
    });
});

test('turno de chat na fila autentica o usuário antes de executar as tools', function () {
    $user = actingAsTenantUser();

    $conversation = AiConversation::query()->create([
        'user_id' => $user->id,
        'title' => 'Fila',
        'context_key' => 'partners.clients',
        'context' => [],
        'status' => 'active',
    ]);

    Auth::logout();
    Auth::setUser(User::factory()->create());

    expect(Auth::id())->not->toBe($user->id);

    $service = Mockery::mock(AiChatService::class);
    $service->shouldReceive('loadConversation')->once()->andReturn($conversation);
    $service->shouldReceive('completeMessageTurn')->once()->andReturnUsing(
        function () use ($conversation, $user) {
            expect(Auth::id())->toBe($user->id);

            $result = json_decode((string) (new LookupPartnersTool(new AiAssistantContext))->handle(
                new Request(['search' => '']),
            ), true);

            expect($result['error'])->toBe('Informe um termo de busca.');

            return ['conversation' => $conversation, 'ui_actions' => []];
        },
    );

    $job = new ProcessAiChatTurnJob(
        turn: 'message',
        conversationId: $conversation->id,
        userId: $user->id,
        contextArray: [],
        message: 'buscar cliente',
    );

    $job->handle($service);

    expect(Auth::user())->toBeNull();
});

test('eventos ShouldBroadcastNow implementam ShouldRescue', function () {
    $paths = array_merge(
        glob(app_path('Events/Realtime/*.php')) ?: [],
        glob(app_path('Events/Field/*.php')) ?: [],
    );

    foreach ($paths as $path) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($path, strlen(app_path()) + 1));

        if (! class_exists($class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->implementsInterface(ShouldBroadcastNow::class)) {
            expect($reflection->implementsInterface(ShouldRescue::class))
                ->toBeTrue("{$class} deve implementar ShouldRescue");
        }
    }
});

test('flareia no lambda usa Bref sender e não enfileira erros na fila default', function () {
    putenv('LAMBDA_TASK_ROOT=/var/task');
    $_ENV['LAMBDA_TASK_ROOT'] = '/var/task';

    $flareia = require config_path('flareia.php');

    expect($flareia['async_via_queue'])->toBeFalse()
        ->and($flareia['sender']['class'])->toBe(LaravelBrefSender::class)
        ->and($flareia['sender']['config']['connection'])->toBe('sqs');

    putenv('LAMBDA_TASK_ROOT');
    unset($_ENV['LAMBDA_TASK_ROOT'], $_SERVER['LAMBDA_TASK_ROOT']);
});

test('pusher no lambda usa timeout curto na API REST', function () {
    putenv('LAMBDA_TASK_ROOT=/var/task');
    $_ENV['LAMBDA_TASK_ROOT'] = '/var/task';

    $broadcasting = require config_path('broadcasting.php');

    expect($broadcasting['connections']['pusher']['client_options'])
        ->toMatchArray(['connect_timeout' => 2, 'timeout' => 3]);

    putenv('LAMBDA_TASK_ROOT');
    unset($_ENV['LAMBDA_TASK_ROOT'], $_SERVER['LAMBDA_TASK_ROOT']);
});

test('pusher mantém host customizado para soketi', function () {
    $previous = getenv('PUSHER_HOST');

    putenv('PUSHER_HOST=soketi');
    $_ENV['PUSHER_HOST'] = 'soketi';

    $broadcasting = require config_path('broadcasting.php');

    expect($broadcasting['connections']['pusher']['options']['host'])->toBe('soketi');

    if ($previous !== false) {
        putenv('PUSHER_HOST='.$previous);
        $_ENV['PUSHER_HOST'] = $previous;
    }
});

test('o construtor não grava no projeto quando a função é o lambda', function () {
    putenv('LAMBDA_TASK_ROOT=/var/task');
    $_ENV['LAMBDA_TASK_ROOT'] = '/var/task';

    config(['construtor.compile_function' => null]);
    $pageId = (string) Str::uuid();
    $target = resource_path('js/construtor-pages/'.$pageId);

    app(PageFileSyncService::class)->syncFiles($pageId, [
        'Page.tsx' => 'export default function Page() { return null; }',
    ]);

    expect(is_dir($target))->toBeFalse()
        ->and(app(CompileGate::class)->compile(['Page.tsx' => 'export default function Page() { return null; }'], $pageId)['errors'][0])
        ->toBe(LambdaRuntime::compilationUnavailableMessage())
        ->and(app(ConstrutorPreviewService::class)->bundleForPreview(['Page.tsx' => 'x'])['errors'][0])
        ->toBe(LambdaRuntime::compilationUnavailableMessage());
});

test('no lambda com a função de compilação configurada, o construtor compila por ela', function () {
    putenv('LAMBDA_TASK_ROOT=/var/task');
    $_ENV['LAMBDA_TASK_ROOT'] = '/var/task';
    config(['construtor.compile_function' => 'gestaohub-prod-construtorCompileV2', 'construtor.compile_in_tests' => true]);

    $compiler = Mockery::mock(ConstrutorCompileClient::class);
    $compiler->shouldReceive('bundle')->once()->with(Mockery::type('array'), 'Page.tsx')
        ->andReturn(['success' => true, 'bundle' => 'bundle', 'errors' => []]);
    app()->instance(ConstrutorCompileClient::class, $compiler);

    expect(app(CompileGate::class)->compile(['Page.tsx' => 'export default function Page() { return null; }'], (string) Str::uuid()))
        ->toBe(['valid' => true, 'errors' => []]);
});

test('falha da função de compilação é de infraestrutura, não erro do código da tela', function () {
    expect(LambdaRuntime::isCompileInfraFailure([LambdaRuntime::compilationUnavailableMessage()]))->toBeTrue()
        ->and(LambdaRuntime::isCompileInfraFailure(['Page.tsx:3: Unexpected token']))->toBeFalse()
        ->and(LambdaRuntime::isCompileInfraFailure([]))->toBeFalse();
});
