<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use NpmWeb\LaravelHealthCheck\HealthCheckManager;

class RoutesTest extends TestCase
{
    private $savedEnv;

    protected function setUp(): void
    {
        // Test the shipped default, whatever the shell exports.
        $this->savedEnv = getenv('HEALTH_CHECK_ROUTES_ENABLED');
        putenv('HEALTH_CHECK_ROUTES_ENABLED');
        unset($_ENV['HEALTH_CHECK_ROUTES_ENABLED'], $_SERVER['HEALTH_CHECK_ROUTES_ENABLED']);

        parent::setUp();
        CountingHealthCheck::$runs = [];
        CountingHealthCheck::$built = [];
        $this->app->make(HealthCheckManager::class)->extend('counting', function () {
            return new CountingHealthCheck;
        });
    }

    public function test_routes_are_not_registered_by_default()
    {
        $this->assertFalse($this->app['config']->get('laravel-health-check.routes.enabled'));
        $this->get('/monitor/health')->assertNotFound();
        $this->get('/monitor/health/counting.first')->assertNotFound();
        $this->assertSame([], CountingHealthCheck::$runs);
    }
    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->savedEnv !== false) {
            putenv('HEALTH_CHECK_ROUTES_ENABLED='.$this->savedEnv);
            $_ENV['HEALTH_CHECK_ROUTES_ENABLED'] = $_SERVER['HEALTH_CHECK_ROUTES_ENABLED'] = $this->savedEnv;
        }
    }
}
