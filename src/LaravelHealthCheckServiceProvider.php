<?php namespace NpmWeb\LaravelHealthCheck;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use NpmWeb\LaravelHealthCheck\Controllers\HealthCheckController;

class LaravelHealthCheckServiceProvider extends ServiceProvider {

    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = false;

    const DEFAULT_ROUTE_MIDDLEWARE = ['throttle:60,1'];

    protected $configFilePath;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->configFilePath = __DIR__.'/../config/config.php';
    }

    /**
     * Bootstrap the application events.
     *
     * The HTTP routes are only registered when the host turns them on with
     * `laravel-health-check.routes.enabled`, and they always carry the
     * middleware the host configures in `laravel-health-check.routes.middleware`.
     *
     * @return void
     */
    public function boot()
    {
        $this->publishes([ $this->configFilePath => config_path('laravel-health-check.php')]);
        $this->loadViewsFrom(__DIR__.'/../views', 'laravel-health-check');

        $routes = (array) config('laravel-health-check.routes', []);
        if (!empty($routes['enabled'])) {
            $prefix = trim($routes['prefix'] ?? 'monitor/health', '/');
            // mergeConfigFrom() is shallow: a host 'routes' array without a
            // 'middleware' key must still get the default throttle.
            $middleware = array_key_exists('middleware', $routes)
                ? (array) $routes['middleware']
                : self::DEFAULT_ROUTE_MIDDLEWARE;
            Route::middleware($middleware)
                ->group(function () use ($prefix) {
                    Route::get($prefix, [HealthCheckController::class, 'index']);
                    Route::get($prefix.'/{health}', [HealthCheckController::class, 'show']);
                });
        }
    }

    /**
     * Register the service provider.
     *
     * Binds an array of HealthCheckInterface to 'health-checks' in IoC
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom( $this->configFilePath, 'laravel-health-check' );

        $this->app->singleton(HealthCheckManager::class, function ($app) {
            return new HealthCheckManager($app);
        });

        $this->app->bind('health-checks', function ($app) {
            return $app->make(HealthCheckManager::class)->configuredChecks();
        });
    }

}
