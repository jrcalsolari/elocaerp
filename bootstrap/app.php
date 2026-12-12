<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\BindLocationAccess;
use App\Http\Middleware\EnsureCompanyModuleEnabled;
use App\Http\Middleware\EnsureFieldMobileTokenScope;
use App\Http\Middleware\EnsureMasterUser;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRoutePermission;
use App\Http\Middleware\EnsureTenancyInitialized;
use App\Http\Middleware\EnsureTenantMfaSatisfied;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\ForceRequestRootUrl;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\InitializeDemoTenant;
use App\Http\Middleware\SetPermissionsTeamId;
use FlareIA\Sdk\Laravel\FlareIA;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            ForceRequestRootUrl::class,
            InitializeDemoTenant::class,
        ]);

        $middleware->api(prepend: [
            InitializeDemoTenant::class,
        ]);

        $middleware->web(append: [AddSecurityHeaders::class]);
        $middleware->api(append: [AddSecurityHeaders::class]);

        $middleware->alias([
            'master' => EnsureMasterUser::class,
            'tenant.initialized' => EnsureTenancyInitialized::class,
            'tenant.member' => EnsureUserBelongsToTenant::class,
            'permission.team' => SetPermissionsTeamId::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'route.permission' => EnsureRoutePermission::class,
            'company.module' => EnsureCompanyModuleEnabled::class,
            'location.access' => BindLocationAccess::class,
            'field.token.scope' => EnsureFieldMobileTokenScope::class,
        ]);

        $middleware->statefulApi();

        // API Gateway encaminha o host e o esquema originais. Sem isso o Laravel
        // gera URL http e ignora o IP do cliente. Só vale no Lambda.
        if (getenv('LAMBDA_TASK_ROOT')) {
            $middleware->trustProxies(at: '*');
        }

        $middleware->web(append: [
            EnsurePasswordChanged::class,
            EnsureTenantMfaSatisfied::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        FlareIA::handles($exceptions);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            return Inertia::render('Errors/NotFound')
                ->toResponse($request)
                ->setStatusCode(404);
        });
    })->create();
