<?php

namespace App\Providers;

use App\Auth\LocerpSanctumGuard;
use App\Http\Controllers\TenantAssetsController;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\ReturnEntry;
use App\Models\Sanctum\PersonalAccessToken;
use App\Models\Shipment;
use App\Models\TicketDetail;
use App\Models\User;
use App\Observers\AutomationCommercialDocumentObserver;
use App\Observers\AutomationEntityTriggerObserver;
use App\Observers\AutomationFinancialTitleObserver;
use App\Observers\ListRecordObserver;
use App\Observers\TicketDetailListRecordObserver;
use App\Observers\UserTenantMemberObserver;
use App\Services\Status\StatusTransitionContext;
use App\Support\Activation\ActivationExecutionIsolator;
use App\Support\Api\ApiLabelPresenter;
use App\Support\Automation\AutomationFilterScopeRegistry;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleRegistry;
use App\View\Composers\AppBrandingComposer;
use App\View\Composers\PrintBrandingComposer;
use Illuminate\Auth\RequestGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Controllers\TenantAssetsController as StanclTenantAssetsController;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ApiLabelPresenter::class);
        $this->app->singleton(StatusModuleRegistry::class);
        $this->app->scoped(StatusCatalogRepository::class);
        $this->app->scoped(StatusTransitionContext::class);
        $this->app->bind(StanclTenantAssetsController::class, TenantAssetsController::class);

        /**
         * O log de uso de IA grava por uma conexão própria (mesmo banco da central): uma transação desfeita
         * de quem chamou a IA (ensaio de ação, rodada de avaliação) não pode apagar o consumo que o provedor cobrou.
         */
        $usageConnection = (string) config('ai_usage.connection', 'central');

        if ($usageConnection !== 'central' && config("database.connections.{$usageConnection}") === null) {
            config(["database.connections.{$usageConnection}" => config('database.connections.central')]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('inbound-webhook', function (Request $request) {
            return Limit::perMinute((int) config('automation.inbound_webhooks.rate_limit_per_minute', 120))
                ->by('inbound-webhook:'.(tenant('id') ?? 'central').':'.$request->route('token'));
        });

        RateLimiter::for('ai', function (Request $request) {
            return Limit::perMinute((int) config('ai_assistant.limits.requests_per_minute', 20))
                ->by('ai:'.($request->user()?->id ?: $request->ip()));
        });

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Auth::extend('sanctum', function ($app, $name, array $config) {
            return tap(new RequestGuard(
                new LocerpSanctumGuard($app['auth'], config('sanctum.expiration'), $config['provider']),
                $app['request'],
                $app['auth']->createUserProvider($config['provider'] ?? null),
            ), function ($guard) use ($app) {
                $app->refresh('request', $guard, 'setRequest');
            });
        });

        $this->omitEmptyCloudEndpoints();

        // O bridge publica outra rota de URL pré-assinada, sem o prefixo do tenant.
        // O upload temporário da aplicação é o que vale.
        config(['bref.uploads.route' => null]);

        // Chaves OAuth ficam no storage central; tenancy sufixa storage_path() por tenant.
        // No Lambda esse diretório é somente leitura: os arquivos oauth-*.key entram no pacote.
        Passport::loadKeysFrom(base_path('storage'));

        Passport::tokensExpireIn(now()->addDays(15));
        Passport::refreshTokensExpireIn(now()->addDays(30));

        Gate::define('viewApiDocs', fn (?User $user = null) => app()->environment('local') || $user?->isMaster() === true);

        Gate::before(function (?User $user) {
            return $user?->isMaster() ? true : null;
        });

        Event::subscribe(ActivationExecutionIsolator::class);

        View::composer('app', AppBrandingComposer::class);
        View::composer(['financial.prints.layout', 'reports.layout'], PrintBrandingComposer::class);

        $listObserver = ListRecordObserver::class;
        CommercialDocument::observe($listObserver);
        CommercialDocument::observe(AutomationCommercialDocumentObserver::class);
        FinancialTitle::observe($listObserver);
        FinancialTitle::observe(AutomationFinancialTitleObserver::class);

        $entityTriggerObserver = AutomationEntityTriggerObserver::class;
        foreach (AutomationFilterScopeRegistry::modelToScopeMap() as $modelClass => $scope) {
            if (in_array($modelClass, [CommercialDocument::class, FinancialTitle::class], true)) {
                continue;
            }
            $modelClass::observe($entityTriggerObserver);
        }
        FiscalDocument::observe($listObserver);
        Inspection::observe($listObserver);
        Shipment::observe($listObserver);
        ReturnEntry::observe($listObserver);
        BillingCycle::observe($listObserver);
        TicketDetail::observe(TicketDetailListRecordObserver::class);
        User::observe(UserTenantMemberObserver::class);
    }

    /**
     * Um endpoint vazio (AWS_ENDPOINT=) é repassado ao cliente S3 e quebra a
     * assinatura. No Lambda as variáveis ficam ausentes e o SDK usa o S3 real.
     */
    private function omitEmptyCloudEndpoints(): void
    {
        foreach (['s3', 's3_temporary'] as $disk) {
            $config = config("filesystems.disks.{$disk}");

            if (! is_array($config)) {
                continue;
            }

            foreach (['endpoint', 'url'] as $key) {
                if (! array_key_exists($key, $config) || $config[$key] === null || $config[$key] === '') {
                    unset($config[$key]);
                }
            }

            config(["filesystems.disks.{$disk}" => $config]);
        }
    }
}
