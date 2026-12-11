<?php namespace NpmWeb\LaravelHealthCheck\Controllers;

use Illuminate\Support\Facades\Response;
use NpmWeb\LaravelHealthCheck\HealthCheckManager;

/**
 * Routes are registered only when `laravel-health-check.routes.enabled` is
 * true, behind the middleware in `laravel-health-check.routes.middleware`.
 */
class HealthCheckController {

    protected $manager;

    public function __construct(HealthCheckManager $manager) {
        $this->manager = $manager;
    }

    public function index()
    {
        return Response::json([
            'status' => 'success',
            'checks' => $this->manager->configuredCheckNames(),
        ]);
    }

    public function show($checkName)
    {
        $check = is_string($checkName) ? $this->manager->configuredCheck($checkName) : null;
        if ($check === null) {
            return Response::json(['status' => false, 'error' => 'unknown check'], 404);
        }

        return Response::json([
            'status' => $this->manager->runCheck($check),
        ]);
    }
}
