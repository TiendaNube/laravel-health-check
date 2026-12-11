laravel-health-check
====================

Runs health checks on a Laravel app: database, filesystem disks, Flysystem
connections, outbound web services and mail.

Install
=======

    composer require tiendanube/laravel-health-check

Register the service provider.

Laravel 11 and later: append it to `bootstrap/providers.php`:

    return [
        App\Providers\AppServiceProvider::class,
        NpmWeb\LaravelHealthCheck\LaravelHealthCheckServiceProvider::class,
    ];

Laravel 9 and 10: add it to the existing `providers` array in `config/app.php`
(keep the providers that are already there):

    'providers' => [
        ...
        NpmWeb\LaravelHealthCheck\LaravelHealthCheckServiceProvider::class,
    ],

Publish and edit the config:

    php artisan vendor:publish --provider="NpmWeb\LaravelHealthCheck\LaravelHealthCheckServiceProvider"

Using the checks from your own controller
=========================================

    $manager = app(NpmWeb\LaravelHealthCheck\HealthCheckManager::class);
    foreach ($manager->configuredChecks() as $check) {
        $healthy = $manager->runCheck($check); // reuses results for `cache_ttl` seconds
    }

`$check->check()` still works and always runs the real check.

HTTP routes (off by default)
============================

The package can register `GET monitor/health` (list of check names) and
`GET monitor/health/{name}` (run one check). They are **off by default**,
because the list reveals your connection, disk and service names and each call
hits the real backend. To turn them on, put them behind your own access control:

    'routes' => [
        'enabled' => true,
        'prefix' => 'monitor/health',
        'middleware' => ['auth.basic', 'throttle:60,1'],
    ],

If you set `routes` without a `middleware` key, the default `throttle:60,1`
still applies; set `'middleware' => []` to remove it.

Route results are reused for `cache_ttl` seconds (default 30), so the request
rate does not drive backend work. Concurrent callers wait on a lock whose lease
is `lock_seconds` (default 60). Use a shared cache store (Redis, Memcached or
database) when you run several servers.

Checks
======

* `database`: `true` for the default connection, or connection names.
* `filesystem`: disk names from `config/filesystems.php`. Reads only the first
  entry of the root listing; an empty disk that answers is healthy.
* `webservice`: per instance `url`, plus `connect_timeout` (2s), `timeout` (5s),
  `max_bytes` (1 MiB), `allow_redirects` (false) and an optional `check`
  callback that receives the PSR-7 response. Without a callback, any 2xx is
  healthy. `timeout` covers the whole check, redirects included. Needs
  `guzzlehttp/guzzle` ^7.2 and `ext-curl`.
* `mail`: per instance `email`, `method` (`send` or `queue`) and `interval`
  (3600s). It sends at most one message per interval; other calls reuse the
  last result. Needs a cache store; if the cache fails, the check fails
  instead of sending.

Tests
=====

    composer install
    vendor/bin/phpunit
