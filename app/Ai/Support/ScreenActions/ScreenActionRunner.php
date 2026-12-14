<?php

namespace App\Ai\Support\ScreenActions;

use Closure;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Executa uma ação de tela pela PRÓPRIA rota: mesmos middlewares de permissão/tenant/módulo, mesmo FormRequest,
 * mesmo controller e Service do clique no botão. A validação usa o mesmo caminho, mas para antes do controller.
 * Flash e erros gravados na sessão pela ação são lidos e devolvidos ao agente, sem vazar para a tela.
 */
class ScreenActionRunner
{
    private const MESSAGE_KEYS = ['success', 'error', 'warning', 'info', 'status', 'message'];

    private const FAILURE_KEYS = ['error'];

    /** @var list<Model>|null */
    private static ?array $created = null;

    /** @var array<string, list<array{label: string, value: string}>> resumo do último ensaio por ação/registro */
    private static array $dryRunResults = [];

    /** Dispatcher onde o coletor de registros criados já está ouvindo (o container muda entre testes/workers). */
    private static ?int $listeningOn = null;

    public function __construct(private readonly Router $router) {}

    /**
     * Permissão, módulo, registro e FormRequest — tudo menos gravar.
     *
     * @param  array<string, mixed>  $payload
     */
    public function validate(ScreenAction $action, ?string $recordId, array $payload): ScreenActionOutcome
    {
        return $this->run($action, $recordId, $payload, function (Request $request) use ($action): Response {
            if ($action->formRequest !== null) {
                $this->makeFormRequest($action->formRequest, $request)->validateResolved();
            }

            return new Response('', 204);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  class-string<Model>|null  $screenModel  model principal da tela, para achar o registro criado
     */
    public function execute(ScreenAction $action, ?string $recordId, array $payload, ?string $screenModel = null): ScreenActionOutcome
    {
        $this->listenForCreatedModels();
        self::$created = [];

        try {
            $outcome = $this->run($action, $recordId, $payload, function (Request $request, Route $route): Response {
                return $this->router->prepareResponse($request, $route->run());
            });

            $created = collect(self::$created ?? []);
        } finally {
            self::$created = null;
        }

        if (! $outcome->ok) {
            return $outcome;
        }

        $model = $action->recordModel ?? $screenModel;
        $createdRecord = $model !== null ? $created->first(fn (Model $item) => $item instanceof $model) : null;

        return new ScreenActionOutcome(
            ok: true,
            message: $outcome->message,
            record: $outcome->record,
            resultRecordId: $createdRecord?->getKey() !== null ? (string) $createdRecord->getKey() : ($outcome->record?->getKey() !== null ? (string) $outcome->record->getKey() : null),
        );
    }

    /**
     * Ensaio: executa a ação pelo caminho real dentro de uma transação desfeita, com broadcast, filas, e-mails e
     * notificações suspensos. Pega as regras que moram no Service (ex.: estoque, depósito obrigatório) antes do
     * cartão de confirmação. Ações com efeito fora do banco (config no_dry_run) não são ensaiadas.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dryRun(ScreenAction $action, ?string $recordId, array $payload, ?string $screenModel = null): ScreenActionOutcome
    {
        unset(self::$dryRunResults[$this->dryRunKey($action, $recordId)]);

        if ($this->skipsDryRun($action)) {
            return new ScreenActionOutcome(true);
        }

        $connections = array_values(array_unique(array_filter([
            DB::getDefaultConnection(),
            tenancy()->initialized ? 'tenant' : null,
            (string) config('tenancy.database.central_connection', 'central'),
        ])));
        $roots = [
            'events' => Event::getFacadeRoot(),
            'bus' => Bus::getFacadeRoot(),
            'mail' => Mail::getFacadeRoot(),
            'notifications' => Notification::getFacadeRoot(),
            'queue' => Queue::getFacadeRoot(),
        ];
        $modelDispatcher = Model::getEventDispatcher();
        $opened = [];

        try {
            foreach ($connections as $connection) {
                DB::connection($connection)->beginTransaction();
                $opened[] = $connection;
            }

            Event::fake([fn (string $name) => class_exists($name) && is_a($name, ShouldBroadcast::class, true)]);
            Bus::fake();
            Mail::fake();
            Notification::fake();
            Queue::fake();

            $before = $recordId !== null ? $this->resolveRecord($action, $recordId) : null;
            $beforeSummary = $before !== null ? $this->resultSummary($before) : [];
            $outcome = $this->execute($action, $recordId, $payload, $screenModel);
            $result = $outcome->ok ? $this->resultRecord($action, $outcome, $screenModel) : null;

            if ($result !== null) {
                self::$dryRunResults[$this->dryRunKey($action, $recordId)] = array_values(array_filter(
                    $this->resultSummary($result),
                    fn (array $row) => ! in_array($row, $beforeSummary, true),
                ));
            }

            return $outcome;
        } catch (Throwable $exception) {
            report($exception);

            return new ScreenActionOutcome(true);
        } finally {
            foreach (array_reverse($opened) as $connection) {
                DB::connection($connection)->rollBack();
            }

            Event::swap($roots['events']);
            Bus::swap($roots['bus']);
            Mail::swap($roots['mail']);
            Notification::swap($roots['notifications']);
            Queue::swap($roots['queue']);

            if ($modelDispatcher !== null) {
                Model::setEventDispatcher($modelDispatcher);
            }
        }
    }

    /**
     * Valores que o último ensaio desta ação produziu (ex.: total com preços da tabela), para o cartão.
     *
     * @return list<array{label: string, value: string}>
     */
    public function dryRunResult(ScreenAction $action, ?string $recordId): array
    {
        return self::$dryRunResults[$this->dryRunKey($action, $recordId)] ?? [];
    }

    private function dryRunKey(ScreenAction $action, ?string $recordId): string
    {
        return $action->routeName.'|'.($recordId ?? '');
    }

    private function resultRecord(ScreenAction $action, ScreenActionOutcome $outcome, ?string $screenModel): ?Model
    {
        if ($action->method === 'DELETE') {
            return null;
        }

        $record = $outcome->resultRecordId !== null && $outcome->record !== null && (string) $outcome->record->getKey() === $outcome->resultRecordId
            ? $outcome->record
            : null;

        if ($record === null && $outcome->resultRecordId !== null) {
            $model = $action->recordModel ?? $screenModel ?? ($outcome->record !== null ? $outcome->record::class : null);
            $record = $model !== null ? $model::query()->find($outcome->resultRecordId) : null;
        }

        return $record?->fresh() ?? $record;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function resultSummary(Model $record): array
    {
        $rows = [];

        if (method_exists($record, 'items')) {
            try {
                $items = $record->items()->with('product')->get();
            } catch (Throwable) {
                $items = collect();
            }

            foreach ($items as $item) {
                $unitPrice = $item->getAttribute('unit_price');

                if (! is_numeric($unitPrice) || (float) $unitPrice === 0.0) {
                    continue;
                }

                $name = $item->product?->name ?? $item->getAttribute('description') ?? 'Item';
                $quantity = rtrim(rtrim(number_format((float) $item->getAttribute('quantity'), 4, ',', '.'), '0'), ',');
                $rows[] = ['label' => 'Preço', 'value' => "{$name}: {$quantity} × ".$this->money($unitPrice).' = '.$this->money($item->getAttribute('total') ?? (float) $unitPrice * (float) $item->getAttribute('quantity'))];
            }
        }

        foreach ((array) config('ai_assistant.screen_actions.result_money_attributes', []) as $attribute => $label) {
            $value = $record->getAttribute($attribute);

            $sameAsTotal = $attribute !== 'total' && is_numeric($record->getAttribute('total')) && (float) $value === (float) $record->getAttribute('total');

            if (is_numeric($value) && (float) $value !== 0.0 && ! $sameAsTotal) {
                $rows[] = ['label' => (string) $label, 'value' => $this->money($value)];
            }
        }

        return $rows;
    }

    private function money(mixed $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }

    public function skipsDryRun(ScreenAction $action): bool
    {
        foreach ((array) config('ai_assistant.screen_actions.no_dry_run', []) as $pattern) {
            if (is_string($pattern) && Str::is($pattern, $action->routeName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Request da ação já vinculada ao registro, para ler regras do FormRequest que dependem dele.
     */
    public function boundRequest(ScreenAction $action, ?string $recordId): ?Request
    {
        if ($action->requiresRecord() && ($recordId === null || $recordId === '')) {
            return null;
        }

        try {
            return $this->bindRoute($action, $recordId, [], app('request'))[0];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Registro vinculado à ação, resolvido pelo binding da rota (escopos globais, filiais e tenant valem).
     */
    public function resolveRecord(ScreenAction $action, ?string $recordId): ?Model
    {
        if (! $action->requiresRecord() || $recordId === null || $recordId === '') {
            return null;
        }

        try {
            [, $route] = $this->bindRoute($action, $recordId, [], app('request'));
        } catch (Throwable) {
            return null;
        }

        $record = $route->parameter((string) $action->recordParameter);

        return $record instanceof Model ? $record : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(Request, Route): Response  $terminal
     */
    private function run(ScreenAction $action, ?string $recordId, array $payload, Closure $terminal): ScreenActionOutcome
    {
        if ($action->requiresRecord() && ($recordId === null || $recordId === '')) {
            return ScreenActionOutcome::failure('Esta ação precisa do record_id do registro (id/UUID). Use LookupRecordsTool com target=record ou as ferramentas de consulta da tela.');
        }

        $app = app();
        $current = $app->make('request');
        $session = $this->session();
        $snapshot = $session?->all();
        $record = null;

        try {
            [$request, $route] = $this->bindRoute($action, $recordId, $payload, $current);
            $record = $action->requiresRecord() ? $route->parameter((string) $action->recordParameter) : null;

            $app->instance('request', $request);
            Facade::clearResolvedInstance('request');

            $response = (new Pipeline($app))
                ->send($request)
                ->through($this->middlewareFor($route))
                ->then(fn (Request $passed) => $terminal($passed, $route));

            $flashed = $session !== null ? $this->flashedSince($session, $snapshot ?? []) : [];

            return $this->interpret($response, $flashed, $record instanceof Model ? $record : null);
        } catch (ValidationException $exception) {
            return ScreenActionOutcome::failure('Validação falhou.', $exception->errors());
        } catch (ModelNotFoundException) {
            return ScreenActionOutcome::failure('Registro não encontrado para esta ação (record_id inválido, de outra filial ou excluído). Consulte o id com LookupRecordsTool target=record.');
        } catch (AuthorizationException) {
            return ScreenActionOutcome::failure('Seu perfil não tem permissão para esta ação.');
        } catch (HttpExceptionInterface $exception) {
            return ScreenActionOutcome::failure(match ($exception->getStatusCode()) {
                403 => $exception->getMessage() !== '' && $exception->getMessage() !== 'Forbidden' ? $exception->getMessage() : 'Seu perfil não tem permissão para esta ação.',
                404 => 'A tela recusou: o registro ou algum id do payload não é aceito por esta ação (tipo diferente, inelegível ou inexistente). Confira os ids com LookupRecordsTool e explique ao usuário.',
                default => $exception->getMessage() !== '' ? $exception->getMessage() : 'A ação foi recusada pela tela.',
            });
        } catch (InvalidArgumentException|DomainException $exception) {
            return ScreenActionOutcome::failure($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return ScreenActionOutcome::failure('Não foi possível concluir a ação por um erro interno. Nada foi alterado pelo assistente além do que a tela registra; tente pela tela ou acione o suporte.');
        } finally {
            $app->instance('request', $current);
            Facade::clearResolvedInstance('request');

            if ($session !== null && $snapshot !== null) {
                $session->flush();
                $session->put($snapshot);
            }
        }
    }

    /**
     * Cópia da rota com o parâmetro do registro já resolvido pelo binding implícito do Laravel.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: Request, 1: Route}
     */
    private function bindRoute(ScreenAction $action, ?string $recordId, array $payload, Request $current): array
    {
        $original = RouteFacade::getRoutes()->getByName($action->routeName);

        if ($original === null) {
            throw new InvalidArgumentException('Ação indisponível: rota não encontrada.');
        }

        $route = clone $original;
        $parameters = $action->recordParameter !== null ? [$action->recordParameter => (string) $recordId] : [];

        foreach (['parameters', 'originalParameters'] as $property) {
            (new ReflectionProperty(Route::class, $property))->setValue($route, $parameters);
        }

        $uri = '/'.ltrim((string) preg_replace_callback(
            '/\{(\w+)\??\}/',
            fn (array $match) => rawurlencode((string) ($parameters[$match[1]] ?? '')),
            $route->uri(),
        ), '/');

        $request = Request::create($uri, $action->method, $payload, [], [], [
            'HTTP_HOST' => $current->getHttpHost(),
            'HTTPS' => $current->isSecure() ? 'on' : 'off',
            'REMOTE_ADDR' => $current->ip() ?? '127.0.0.1',
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml',
            'HTTP_REFERER' => $current->headers->get('referer') ?? $current->fullUrl(),
        ]);
        $request->setUserResolver(fn ($guard = null) => auth()->guard($guard)->user());
        $request->setRouteResolver(fn () => $route);

        if (($session = $this->session()) !== null) {
            $request->setLaravelSession($session);
        }

        $route->setContainer(app());
        $this->router->substituteBindings($route);
        $this->router->substituteImplicitBindings($route);

        return [$request, $route];
    }

    /**
     * Middlewares da rota (permissão, tenant, filial, módulo), sem os grupos que só fazem sentido no navegador.
     *
     * @return list<mixed>
     */
    private function middlewareFor(Route $route): array
    {
        $skip = $this->router->resolveMiddleware((array) config('ai_assistant.screen_actions.skip_middleware', ['web']));

        return array_values(array_filter(
            $this->router->gatherRouteMiddleware($route),
            fn ($middleware) => ! in_array($middleware, $skip, true),
        ));
    }

    /**
     * @param  array<string, mixed>  $flashed
     */
    private function interpret(Response $response, array $flashed, ?Model $record): ScreenActionOutcome
    {
        $errors = $flashed['errors'] ?? null;
        $fieldErrors = match (true) {
            $errors instanceof ViewErrorBag => $errors->getBag('default')->getMessages(),
            $errors instanceof MessageBag => $errors->messages(),
            default => [],
        };

        foreach (self::FAILURE_KEYS as $key) {
            if (is_string($flashed[$key] ?? null) && $flashed[$key] !== '') {
                return ScreenActionOutcome::failure($flashed[$key], $fieldErrors);
            }
        }

        if ($fieldErrors !== []) {
            return ScreenActionOutcome::failure('A tela recusou a ação.', $fieldErrors);
        }

        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);
            $message = is_array($data) && is_string($data['message'] ?? null) ? $data['message'] : null;

            if ($response->getStatusCode() >= 400) {
                return ScreenActionOutcome::failure($message ?? 'A tela recusou a ação.');
            }

            return new ScreenActionOutcome(true, $message, record: $record);
        }

        if ($response->getStatusCode() >= 400) {
            return ScreenActionOutcome::failure('A tela recusou a ação (HTTP '.$response->getStatusCode().').');
        }

        $message = collect(self::MESSAGE_KEYS)
            ->map(fn (string $key) => $flashed[$key] ?? null)
            ->first(fn ($value) => is_string($value) && $value !== '');

        return new ScreenActionOutcome(true, $message, record: $record);
    }

    /**
     * Chaves que a ação acabou de gravar como flash na sessão.
     *
     * @param  array<string, mixed>  $before
     * @return array<string, mixed>
     */
    private function flashedSince(Session $session, array $before): array
    {
        $previous = (array) data_get($before, '_flash.new', []);
        $keys = array_diff((array) $session->get('_flash.new', []), $previous);

        return collect($keys)->mapWithKeys(fn (string $key) => [$key => $session->get($key)])->all();
    }

    /**
     * @param  class-string<FormRequest>  $class
     */
    private function makeFormRequest(string $class, Request $request): FormRequest
    {
        /** @var FormRequest $form */
        $form = $class::createFrom($request);
        $form->setContainer(app());
        $form->setRedirector(app(Redirector::class));

        return $form;
    }

    private function session(): ?Session
    {
        try {
            return app('session.store');
        } catch (Throwable) {
            return null;
        }
    }

    private function listenForCreatedModels(): void
    {
        $dispatcher = app('events');

        if (self::$listeningOn === spl_object_id($dispatcher)) {
            return;
        }

        self::$listeningOn = spl_object_id($dispatcher);

        $dispatcher->listen('eloquent.created: *', function (string $event, array $data): void {
            if (self::$created !== null && ($data[0] ?? null) instanceof Model) {
                self::$created[] = $data[0];
            }
        });
    }
}
