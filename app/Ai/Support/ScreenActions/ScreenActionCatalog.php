<?php

namespace App\Ai\Support\ScreenActions;

use App\Authorization\RoutePermissionHeuristics;
use App\Authorization\RoutePermissionResolver;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * Descobre as ações de uma tela pelas rotas: tudo que não é GET no prefixo da tela (ex.: operation.sales.*),
 * os filhos diretos do prefixo pai (ex.: stock.transfer para stock.transfers.index) e os prefixos
 * compartilhados da configuração que vinculam o mesmo model da tela (ex.: commercial.documents.cancel).
 */
class ScreenActionCatalog
{
    /** @var array<string, ScreenAction|null> */
    private array $built = [];

    /** @var array<string, array<string, ScreenAction>> ações relacionadas por prefixo de tela */
    private static array $related = [];

    public function __construct(private readonly FormRequestSchemaReader $schemaReader) {}

    /**
     * Ações da tela que o usuário pode executar.
     *
     * @return array<string, ScreenAction>
     */
    public function forScreen(?string $screenRoute, ?User $user = null): array
    {
        $prefix = self::screenPrefix($screenRoute);

        if ($prefix === null) {
            return [];
        }

        $user ??= auth()->user();
        $screenModel = $this->screenModel($screenRoute);
        $actions = [];

        foreach (RouteFacade::getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name) || ! $this->belongsToScreen($name, $prefix, $route, $screenModel)) {
                continue;
            }

            $action = $this->build($route);

            if ($action === null || ! $this->userMay($action, $user)) {
                continue;
            }

            $actions[$name] = $action;
        }

        foreach ($this->relatedActions($prefix, $screenModel) as $name => $action) {
            if (! isset($actions[$name]) && $this->userMay($action, $user)) {
                $actions[$name] = $action;
            }
        }

        ksort($actions);

        return $actions;
    }

    /**
     * Ações de outras telas que partem de um registro desta tela (ex.: o envio parte da locação): criação cujo
     * FormRequest exige, num campo de primeiro nível, um registro da tabela desta tela filtrado pelo tipo da tela.
     * O tipo vem da convenção das rotas (commercial.rentals → rental); sem filtro de tipo a ação não entra.
     *
     * @param  class-string<Model>|null  $screenModel
     * @return array<string, ScreenAction>
     */
    private function relatedActions(string $prefix, ?string $screenModel): array
    {
        if ($screenModel === null) {
            return [];
        }

        $table = (new $screenModel)->getTable();
        $kind = str_replace('-', '_', Str::singular(Str::afterLast(rtrim($prefix, '.'), '.')));

        return self::$related[$prefix] ??= collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(function (Route $route) use ($prefix): bool {
                $name = $route->getName();

                return is_string($name) && ! str_starts_with($name, $prefix) && ! $this->isExcluded($name)
                    && in_array('POST', $route->methods(), true) && $route->parameterNames() === [];
            })
            ->mapWithKeys(function (Route $route) use ($table, $kind): array {
                $action = $this->build($route);

                if ($action?->formRequest === null) {
                    return [];
                }

                foreach ($this->schemaReader->relations($action->formRequest) as $field => $relation) {
                    $types = (array) ($relation['filters']['type'] ?? []);

                    if (! str_contains($field, '.') && $relation['table'] === $table && in_array($kind, $types, true)) {
                        return [$action->routeName => $action];
                    }
                }

                return [];
            })
            ->all();
    }

    public function find(?string $screenRoute, string $actionName, ?User $user = null): ?ScreenAction
    {
        return $this->forScreen($screenRoute, $user)[$actionName] ?? null;
    }

    /**
     * Model principal da tela: o que as próprias rotas da tela vinculam (ex.: {commercialDocument}).
     *
     * @return class-string<Model>|null
     */
    public function screenModel(?string $screenRoute): ?string
    {
        $prefix = self::screenPrefix($screenRoute);

        if ($prefix === null) {
            return null;
        }

        $counts = [];

        foreach (RouteFacade::getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name) || ! str_starts_with($name, $prefix)) {
                continue;
            }

            foreach ($this->boundModels($route) as $model) {
                $counts[$model] = ($counts[$model] ?? 0) + 1;
            }
        }

        arsort($counts);

        return array_key_first($counts);
    }

    /**
     * Prefixo das rotas da tela: operation.sales.index → operation.sales. ; rotas que não são index/show
     * (telas avulsas) só enxergam as próprias subrotas.
     */
    public static function screenPrefix(?string $screenRoute): ?string
    {
        if (! is_string($screenRoute) || $screenRoute === '') {
            return null;
        }

        if (preg_match('/\.(index|show)$/', $screenRoute) === 1) {
            return Str::beforeLast($screenRoute, '.').'.';
        }

        return $screenRoute.'.';
    }

    private function belongsToScreen(string $name, string $prefix, Route $route, ?string $screenModel): bool
    {
        if (str_ends_with($name, '.') || $this->isExcluded($name) || array_diff($route->methods(), ['GET', 'HEAD']) === []) {
            return false;
        }

        if (str_starts_with($name, $prefix)) {
            return true;
        }

        $parent = Str::beforeLast(rtrim($prefix, '.'), '.');

        if ($parent !== rtrim($prefix, '.') && $parent !== '' && str_starts_with($name, $parent.'.')
            && ! str_contains(Str::after($name, $parent.'.'), '.')) {
            $models = $this->boundModels($route);

            return $models === [] || ($screenModel !== null && in_array($screenModel, $models, true));
        }

        foreach ((array) config('ai_assistant.screen_actions.shared_prefixes', []) as $shared) {
            if (is_string($shared) && str_starts_with($name, $shared)) {
                return $screenModel !== null && in_array($screenModel, $this->boundModels($route), true);
            }
        }

        return false;
    }

    private function build(Route $route): ?ScreenAction
    {
        $name = (string) $route->getName();

        if (array_key_exists($name, $this->built)) {
            return $this->built[$name];
        }

        $method = $this->controllerMethod($route);
        $parameterNames = $route->parameterNames();

        if ($method === null || count($parameterNames) > 1) {
            return $this->built[$name] = null;
        }

        $recordParameter = null;
        $recordModel = null;
        $formRequest = null;
        $acceptsPayload = false;

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $class = $type->getName();

            if (is_subclass_of($class, FormRequest::class)) {
                $formRequest = $class;
            } elseif (is_a($class, Request::class, true)) {
                $acceptsPayload = true;
            } elseif (is_subclass_of($class, Model::class) && in_array($parameter->getName(), $parameterNames, true)) {
                $recordParameter = $parameter->getName();
                $recordModel = $class;
            }
        }

        if ($parameterNames !== [] && $recordParameter === null) {
            return $this->built[$name] = null;
        }

        if ($formRequest !== null && $this->schemaReader->requiresFile($formRequest)) {
            return $this->built[$name] = null;
        }

        return $this->built[$name] = new ScreenAction(
            routeName: $name,
            method: collect($route->methods())->first(fn (string $verb) => ! in_array($verb, ['GET', 'HEAD', 'OPTIONS'], true)) ?? 'POST',
            recordParameter: $recordParameter,
            recordModel: $recordModel,
            formRequest: $formRequest,
            acceptsPayload: $acceptsPayload || $formRequest !== null,
            permission: RoutePermissionResolver::permissionFor($name),
            irreversible: $this->matchesAny($name, (array) config('ai_assistant.screen_actions.irreversible', [])),
        );
    }

    private function userMay(ScreenAction $action, ?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->isMaster() || RoutePermissionHeuristics::isAllowlisted($action->routeName)) {
            return true;
        }

        return $action->permission !== null && PermissionChecker::userCan($user, $action->permission);
    }

    /**
     * @return list<class-string<Model>>
     */
    private function boundModels(Route $route): array
    {
        $method = $this->controllerMethod($route);

        if ($method === null) {
            return [];
        }

        $names = $route->parameterNames();

        return collect($method->getParameters())
            ->filter(fn ($parameter) => in_array($parameter->getName(), $names, true))
            ->map(fn ($parameter) => $parameter->getType())
            ->filter(fn ($type) => $type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), Model::class))
            ->map(fn (ReflectionNamedType $type) => $type->getName())
            ->values()
            ->all();
    }

    private function controllerMethod(Route $route): ?ReflectionMethod
    {
        $uses = $route->getAction('uses');

        if (! is_string($uses) || ! str_contains($uses, '@')) {
            return null;
        }

        [$class, $method] = explode('@', $uses, 2);

        try {
            return new ReflectionMethod($class, $method);
        } catch (Throwable) {
            return null;
        }
    }

    private function isExcluded(string $name): bool
    {
        return $this->matchesAny($name, (array) config('ai_assistant.screen_actions.exclude', []));
    }

    /**
     * @param  array<int, mixed>  $patterns
     */
    private function matchesAny(string $name, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (is_string($pattern) && Str::is($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}
