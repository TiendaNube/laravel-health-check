<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use NpmWeb\LaravelHealthCheck\HealthCheckManager;

class ManagerTest extends TestCase
{
    public function test_configured_checks_still_builds_every_check_for_direct_use()
    {
        $manager = new HealthCheckManager($this->app);
        $manager->extend('counting', function () {
            return new CountingHealthCheck;
        });
        $names = array_map(function ($check) {
            return $check->getName();
        }, $manager->configuredChecks());
        $this->assertSame(['counting.first', 'counting.second'], $names);
        $this->assertSame($names, $manager->configuredCheckNames());
    }
}
