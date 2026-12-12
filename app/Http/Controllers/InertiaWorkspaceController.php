<?php

namespace App\Http\Controllers;

use App\Authorization\RoutePermissionHeuristics;
use App\Authorization\RoutePermissionResolver;
use App\Support\Authorization\PermissionChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Partial reload Inertia (modal, filtros, etc.) sem expor parâmetros na URL do browser.
 */
class InertiaWorkspaceController extends Controller
{
    private const INDEX_ACTIONS = [
        'index',
        'receivable',
        'payable',
        'sessions',
        'registerPicker',
        'drilldown',
        'show',
        'studio',
        'dre',
    ];

    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            '_target_route' => ['required', 'string', 'max:160'],
        ]);

        $target = $validated['_target_route'];

        abort_unless($this->isWorkspaceTarget($target), 422, 'Rota alvo inválida para workspace.');

        $this->authorizeTargetRoute($request, $target);

        $route = Route::getRoutes()->getByName($target);
        abort_if($route === null, 404);

        $uri = route($target, [], false);
        $params = $request->except(['_target_route', '_method']);

        $server = array_merge($request->server->all(), [
            'REQUEST_URI' => $uri,
            'REQUEST_METHOD' => 'GET',
            'QUERY_STRING' => http_build_query($params),
        ]);

        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        $forward = Request::create($uri, 'GET', $params, $this->encryptedRequestCookies($request), [], $server);
        $forward->headers->replace($request->headers->all());
        $forward->setLaravelSession($request->session());
        $forward->setUserResolver($request->getUserResolver());

        $response = app()->handle($forward);

        if ($sessionId !== null && $request->hasSession() && $request->session()->getId() !== $sessionId) {
            $request->session()->setId($sessionId);
        }

        $this->discardForwardedCookies($response);

        return $this->normalizeInertiaPageUrl($response, $request);
    }

    /**
     * O kernel aninhado passa de novo pelo EncryptCookies. O bag da request já
     * está descriptografado; reenviá-lo faz o cookie de sessão virar null e o
     * StartSession gerar outro id no mesmo Store. Com o handler de banco ainda
     * marcado como existente pela leitura externa, o write só atualiza o id
     * novo (0 linhas) e o próximo request cai no login.
     *
     * @return array<string, string>
     */
    protected function encryptedRequestCookies(Request $request): array
    {
        $header = $request->headers->get('cookie');

        if (! is_string($header) || $header === '') {
            return [];
        }

        $cookies = [];

        foreach (explode(';', $header) as $part) {
            $part = trim($part);

            if ($part === '' || ! str_contains($part, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $part, 2);
            $name = trim($name);
            $value = trim($value);

            if ($name !== '') {
                $cookies[$name] = $value;
            }
        }

        return $cookies;
    }

    protected function discardForwardedCookies(Response $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
    }

    /**
     * O forward interno é GET com query (modal/filtros); a resposta Inertia não deve
     * propagar essa URL para o browser — só o path visível da aba (Referer / header).
     */
    protected function normalizeInertiaPageUrl(Response $response, Request $browserRequest): Response
    {
        if (! $browserRequest->headers->get('X-Inertia')) {
            return $response;
        }

        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return $response;
        }

        try {
            /** @var array<string, mixed>|null $payload */
            $payload = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $response;
        }

        if (! is_array($payload) || ! array_key_exists('url', $payload)) {
            return $response;
        }

        $payload['url'] = $this->visiblePageUrl($browserRequest);

        $response->setContent(json_encode($payload, JSON_THROW_ON_ERROR));

        return $response;
    }

    protected function visiblePageUrl(Request $request): string
    {
        $explicit = $request->headers->get('X-Workspace-Visible-Url');

        if (is_string($explicit) && str_starts_with($explicit, '/')) {
            return $request->getSchemeAndHttpHost().$explicit;
        }

        $referer = $request->headers->get('Referer');

        if (is_string($referer) && $referer !== '') {
            $path = parse_url($referer, PHP_URL_PATH);

            if (is_string($path) && $path !== '') {
                $scheme = parse_url($referer, PHP_URL_SCHEME) ?: $request->getScheme();
                $host = parse_url($referer, PHP_URL_HOST) ?: $request->getHost();
                $port = parse_url($referer, PHP_URL_PORT);
                $authority = $host.($port ? ":{$port}" : '');

                return "{$scheme}://{$authority}{$path}";
            }
        }

        return $request->getSchemeAndHttpHost().$request->getPathInfo();
    }

    protected function authorizeTargetRoute(Request $request, string $targetRoute): void
    {
        $user = $request->user();

        if ($user === null || $user->isMaster()) {
            return;
        }

        if (RoutePermissionHeuristics::isAllowlisted($targetRoute)) {
            return;
        }

        $permission = RoutePermissionResolver::permissionFor($targetRoute);

        if ($permission === null) {
            abort(403, 'Rota sem permissão mapeada.');
        }

        abort_unless(PermissionChecker::userCan($user, $permission), 403);
    }

    protected function isWorkspaceTarget(string $routeName): bool
    {
        if (str_starts_with($routeName, 'api.') || $routeName === 'inertia.workspace') {
            return false;
        }

        foreach (['.store', '.update', '.destroy', '.bulk-destroy', '.merge', '.convert'] as $suffix) {
            if (str_ends_with($routeName, $suffix)) {
                return false;
            }
        }

        $route = Route::getRoutes()->getByName($routeName);

        if ($route === null || ! in_array('GET', $route->methods(), true)) {
            return false;
        }

        if (str_ends_with($routeName, '.index') || str_ends_with($routeName, '.create')) {
            return true;
        }

        if (str_ends_with($routeName, '.export')) {
            return false;
        }

        $uses = $route->getAction('uses');

        if (is_string($uses) && str_contains($uses, '@')) {
            $method = Str::afterLast($uses, '@');

            return in_array($method, self::INDEX_ACTIONS, true);
        }

        return false;
    }
}
