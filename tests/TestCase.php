<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use NpmWeb\LaravelHealthCheck\LaravelHealthCheckServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [LaravelHealthCheckServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('laravel-health-check.checks', [
            'counting' => ['first' => [], 'second' => []],
        ]);
    }
}
