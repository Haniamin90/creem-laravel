<?php

namespace Creem\Laravel;

use Creem\Laravel\Commands\SyncProductsCommand;
use Creem\Laravel\Commands\WebhookSecretCommand;
use Creem\Laravel\Http\Middleware\VerifyCreemWebhook;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CreemServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/creem.php', 'creem');

        $this->app->singleton(CreemClient::class, function ($app) {
            $config = $app['config']['creem'];

            return new CreemClient(
                apiKey: $config['api_key'],
                baseUrl: $config['api_url'] ?? '',
            );
        });

        $this->app->singleton(Creem::class, function ($app) {
            return new Creem($app->make(CreemClient::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/creem.php' => config_path('creem.php'),
        ], 'creem-config');

        $this->publishes([
            __DIR__.'/../database/migrations/' => database_path('migrations'),
        ], 'creem-migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                WebhookSecretCommand::class,
                SyncProductsCommand::class,
            ]);
        }

        $this->registerRoutes();
        $this->registerMiddleware();
    }

    /**
     * Register the webhook route.
     *
     * It uses no middleware group or alias, because the app may have removed or changed
     * them. CSRF verification only runs in the 'web' group. The signature check comes
     * before the rate limit, so that forged requests can't use up the limit for real ones.
     */
    protected function registerRoutes(): void
    {
        Route::post(
            config('creem.webhook_path', 'creem/webhook'),
            [Http\Controllers\WebhookController::class, 'handle']
        )
            ->middleware([VerifyCreemWebhook::class, ThrottleRequests::class.':120,1,creem-webhook'])
            ->name('creem.webhook');
    }

    /**
     * Register the webhook verification middleware alias.
     */
    protected function registerMiddleware(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('creem.webhook', VerifyCreemWebhook::class);
    }
}
