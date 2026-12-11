<?php namespace NpmWeb\LaravelHealthCheck\Tests;

class DefaultMiddlewareTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        // A host config that only enables the routes replaces the whole
        // default 'routes' array (mergeConfigFrom is shallow).
        $app['config']->set('laravel-health-check.routes', ['enabled' => true]);
    }

    public function test_throttle_applies_when_middleware_key_is_absent()
    {
        $route = $this->app['router']->getRoutes()->match(\Illuminate\Http\Request::create('/monitor/health'));
        $this->assertSame(['throttle:60,1'], $route->middleware());
    }
}
