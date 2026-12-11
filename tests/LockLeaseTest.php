<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use NpmWeb\LaravelHealthCheck\Checks\WebServiceHealthCheck;
use NpmWeb\LaravelHealthCheck\HealthCheckManager;

class LockLeaseTest extends TestCase
{
    private function lease($check)
    {
        $manager = new HealthCheckManager($this->app);
        $method = new \ReflectionMethod($manager, 'lockSeconds');
        $method->setAccessible(true);
        return $method->invoke($manager, $check);
    }

    public function test_lease_outlasts_a_bounded_check()
    {
        $check = new WebServiceHealthCheck;
        $check->configure(['url' => 'https://api.example.com', 'timeout' => 90]);
        $this->assertGreaterThan(90, $this->lease($check));
    }

    public function test_default_lease_for_unbounded_checks()
    {
        $this->assertSame(60, $this->lease(new CountingHealthCheck));
    }
}
