<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use Illuminate\Support\Facades\Route;
use NpmWeb\LaravelHealthCheck\HealthCheckManager;

class EnabledRoutesTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('laravel-health-check.routes.enabled', true);
        $app['config']->set('laravel-health-check.routes.middleware', ['health-guard']);
        $app['router']->aliasMiddleware('health-guard', function ($request, $next) {
            if ($request->header('X-Health-Token') !== 'ok') {
                abort(401);
            }
            return $next($request);
        });
    }

    protected function setUp(): void
    {
        parent::setUp();
        CountingHealthCheck::$runs = [];
        CountingHealthCheck::$built = [];
        $this->app->make(HealthCheckManager::class)->extend('counting', function () {
            return new CountingHealthCheck;
        });
    }

    public function test_host_middleware_guards_index_and_show()
    {
        $this->get('/monitor/health')->assertStatus(401);
        $this->get('/monitor/health/counting.first')->assertStatus(401);
        $this->assertSame([], CountingHealthCheck::$runs);
        $this->assertSame([], CountingHealthCheck::$built);
    }

    public function test_index_lists_names_without_building_checks()
    {
        $this->withHeader('X-Health-Token', 'ok')
            ->get('/monitor/health')
            ->assertOk()
            ->assertJson(['checks' => ['counting.first', 'counting.second']]);
        $this->assertSame([], CountingHealthCheck::$built);
    }

    public function test_show_builds_only_the_requested_check_and_reuses_its_result()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->withHeader('X-Health-Token', 'ok')
                ->get('/monitor/health/counting.second')
                ->assertOk()
                ->assertJson(['status' => true]);
        }
        $this->assertSame(['second'], CountingHealthCheck::$runs);
        $this->assertNotContains('first', CountingHealthCheck::$built);
    }

    public function test_unknown_check_is_404()
    {
        $this->withHeader('X-Health-Token', 'ok')->get('/monitor/health/nope')->assertNotFound();
    }
}
