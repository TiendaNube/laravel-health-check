<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use Illuminate\Support\Facades\Route;
use NpmWeb\LaravelHealthCheck\HealthCheckManager;

class RoutesTest extends TestCase
{
    protected function setUp(): void
    {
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
}
